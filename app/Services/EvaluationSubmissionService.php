<?php

namespace App\Services;

use App\Models\AttemptPanelParticipation;
use App\Models\CategoryResearchTrack;
use App\Models\EvaluationCriterion;
use App\Models\EvaluationFormVersion;
use App\Models\EvaluationScore;
use App\Models\EvaluationSubmission;
use App\Models\EvaluationSubmissionStudentScore;
use App\Models\PresentationAttempt;
use App\Models\PresentationCategory;
use App\Models\PresentationOutcome;
use App\Models\ProposedTitle;
use App\Models\RoomSession;
use App\Models\Student;
use App\Models\SubmissionStatus;
use Illuminate\Support\Facades\DB;

/**
 * First writer for evaluation_submissions/evaluation_scores (confirmed
 * greenfield — zero ::create() calls anywhere before this). One submission
 * row per (attempt, panelist), created the moment PresentationControlService::
 * start() records that panelist's attempt_panel_participation row; scored
 * live from the room-session tablet while the presentation is ONGOING/PAUSED.
 *
 * The builder (EvaluationFormBuilderService) only ever produces GROUP-scope
 * criteria today (individual-scope scoring has no admin UI to drive it, per
 * CLAUDE.md's Evaluation Builder Workspace Redesign notes), so scoring here
 * never sets evaluation_scores.student_id — that column stays reserved for
 * a future INDIVIDUAL_STUDENT-scope UI.
 */
class EvaluationSubmissionService
{
    /**
     * Called from PresentationControlService::start(), inside its own
     * transaction, right after recordPanelParticipation(). Blocks Start
     * entirely (by returning failure) when the category has no active
     * evaluation form assigned — there would be nothing for a panelist to
     * fill out otherwise.
     */
    public function startFor(PresentationAttempt $attempt, RoomSession $session): array
    {
        $room = $session->presentationDateRoom;
        $category = $room->presentationDate->category;

        if ($category->usesTrackEvaluationForms()) {
            $formVersion = $this->trackFormFor($attempt, $category, $failure);

            if (! $formVersion) {
                return $this->failure($failure);
            }
        } else {
            $formVersion = $category->categoryEvaluationForms()
                ->whereNull('effective_until')
                ->first()
                ?->evaluationFormVersion;

            if (! $formVersion) {
                return $this->failure('This category has no evaluation form assigned — assign one before starting.');
            }
        }

        $draftStatusId = SubmissionStatus::where('code', 'DRAFT')->firstOrFail()->id;

        $participations = AttemptPanelParticipation::where('presentation_attempt_id', $attempt->id)
            ->whereNull('participation_ended_at')
            ->get();

        foreach ($participations as $participation) {
            EvaluationSubmission::firstOrCreate(
                [
                    'presentation_attempt_id' => $attempt->id,
                    'panelist_user_id' => $participation->panelist_user_id,
                ],
                [
                    'evaluation_form_version_id' => $formVersion->id,
                    'attempt_panel_participation_id' => $participation->id,
                    'submission_status_id' => $draftStatusId,
                ]
            );
        }

        return ['ok' => true];
    }

    /**
     * The form of the group's track (its leader's, as TrackRouting reads it)
     * when the category requires a track. Null, with $failure set, when the
     * group has no track on the list or that track has no form yet.
     */
    private function trackFormFor(PresentationAttempt $attempt, PresentationCategory $category, ?string &$failure = null): ?EvaluationFormVersion
    {
        $group = $attempt->researchGroup;
        $trackKey = app(TrackRouting::class)->trackOf($group);
        $reference = $group?->group_reference ?? 'This group';

        if ($trackKey === null) {
            $failure = "{$reference} has no research track, so there is no evaluation form for it. Set the group's track first.";

            return null;
        }

        $track = $category->researchTracks()
            ->where('is_active', true)
            ->with('evaluationFormVersion')
            ->get()
            ->first(fn (CategoryResearchTrack $track) => TrackRouting::key($track->name) === $trackKey);

        if (! $track) {
            $failure = "{$reference}'s track is not on this category's track list, so there is no evaluation form for it.";

            return null;
        }

        if (! $track->evaluationFormVersion) {
            $failure = "The {$track->name} track has no evaluation form assigned — assign one before starting.";

            return null;
        }

        return $track->evaluationFormVersion;
    }

    public function saveScore(EvaluationSubmission $submission, EvaluationCriterion $criterion, float $score, ?ProposedTitle $proposedTitle = null): array
    {
        if ($blocked = $this->blockedByStatus($submission)) {
            return $this->failure($blocked);
        }

        $submission->loadMissing('evaluationFormVersion');
        $version = $submission->evaluationFormVersion;

        if ($score < $version->scale_min || $score > $version->scale_max) {
            return $this->failure("Rating must be between {$version->scale_min} and {$version->scale_max}.");
        }

        EvaluationScore::updateOrCreate(
            [
                'evaluation_submission_id' => $submission->id,
                'evaluation_criterion_id' => $criterion->id,
                'proposed_title_id' => $proposedTitle?->id,
            ],
            ['score' => $score]
        );

        $totals = $this->recomputeTotals($submission);

        return ['ok' => true, 'totals' => $totals];
    }

    /**
     * The sample sheet's "Individual (Raw Score)" column — a holistic
     * per-researcher number the panel types directly, not derived from any
     * criterion (Standard mode only; Title Proposal's researchers table has
     * no such column). Stored in evaluation_submission_student_scores, kept
     * separate from evaluation_scores which stays purely criterion-based.
     */
    public function saveStudentScore(EvaluationSubmission $submission, Student $student, ?float $score): array
    {
        if ($blocked = $this->blockedByStatus($submission)) {
            return $this->failure($blocked);
        }

        $submission->loadMissing('evaluationFormVersion');

        if ($submission->evaluationFormVersion->isTechPitch()) {
            return $this->failure('Tech Pitch evaluations do not use individual raw scores.');
        }

        if ($score !== null && ($score < 0 || $score > 100)) {
            return $this->failure('Individual raw score must be between 0 and 100.');
        }

        EvaluationSubmissionStudentScore::updateOrCreate(
            [
                'evaluation_submission_id' => $submission->id,
                'student_id' => $student->id,
            ],
            ['score' => $score]
        );

        return ['ok' => true];
    }

    public function saveOutcome(EvaluationSubmission $submission, ?int $outcomeId): array
    {
        if ($blocked = $this->blockedByStatus($submission)) {
            return $this->failure($blocked);
        }

        if ($this->isAutoScored($submission)) {
            return $this->failure('The remark is set automatically from the score when the evaluation is submitted.');
        }

        $submission->update(['presentation_outcome_id' => $outcomeId]);

        return ['ok' => true];
    }

    public function saveRemarks(EvaluationSubmission $submission, ?string $remarks): array
    {
        if ($blocked = $this->blockedByStatus($submission)) {
            return $this->failure($blocked);
        }

        $submission->update(['remarks' => $remarks]);

        return ['ok' => true];
    }

    public function submit(EvaluationSubmission $submission): array
    {
        if ($blocked = $this->blockedByStatus($submission)) {
            return $this->failure($blocked);
        }

        if ($reason = $this->submitBlockReason($submission)) {
            return $this->failure($reason);
        }

        $update = [
            'submission_status_id' => SubmissionStatus::where('code', 'SUBMITTED')->firstOrFail()->id,
            'submitted_at' => now(),
        ];

        // Standard mode: the remark follows the sheet's own score (the
        // grading rubric, PresentationOutcome::GRADE_BANDS), marked the moment
        // the sheet is submitted — the panel never picks it.
        if ($this->isAutoScored($submission)) {
            $submission->unsetRelation('evaluationScores');
            $totals = $this->recomputeTotals($submission);
            $update['presentation_outcome_id'] = PresentationOutcome::idForGrade($totals['weighted']);
        }

        $submission->update($update);

        return ['ok' => true];
    }

    /**
     * Whether the sheet's remark is computed from its score instead of picked
     * — every Standard-mode sheet (user-directed 2026-10-13). Title Proposal
     * sheets have no single total to grade, so their remark is still picked.
     */
    public function isAutoScored(EvaluationSubmission $submission): bool
    {
        $submission->loadMissing('evaluationFormVersion.applicablePresentationModes');

        return $submission->evaluationFormVersion->applicablePresentationModes->first()?->code !== 'TITLE_PROPOSAL';
    }

    /**
     * Why the sheet can't be submitted yet, or null when it can. The one
     * completeness rule, shared by submit() and the tablet's Submit button
     * (which is disabled with this as its title): every item rated, every
     * researcher's Individual (Raw Score) filled in (Standard mode —
     * user-directed 2026-10-13, a blank one used to go through), and a remark
     * picked when the form has outcomes.
     */
    public function submitBlockReason(EvaluationSubmission $submission): ?string
    {
        $submission->loadMissing('evaluationFormVersion.evaluationCriteria.criterionScope', 'evaluationFormVersion.evaluationCriteria.childCriteria.criterionScope');
        if ($submission->evaluationFormVersion->isTechPitch() && ! $this->hasCompleteTechPitchRubrics($submission->evaluationFormVersion)) {
            return 'Both Presenter and Innovative Pitch rubrics need at least one rated criterion.';
        }

        $missing = $this->countMissingScores($submission);

        if ($missing > 0) {
            return "{$missing} rating(s) still missing — score every item before submitting.";
        }

        $missingIndividual = $this->countMissingStudentScores($submission);

        if ($missingIndividual > 0) {
            return "{$missingIndividual} individual grade(s) still blank — enter every researcher's raw score before submitting.";
        }

        if ($this->outcomeMissing($submission)) {
            return 'Select a remark before submitting.';
        }

        return null;
    }

    /**
     * Researchers with no Individual (Raw Score) yet. Title Proposal sheets
     * have no such column, so they never count.
     */
    public function countMissingStudentScores(EvaluationSubmission $submission): int
    {
        $submission->loadMissing('studentScores', 'evaluationFormVersion.applicablePresentationModes', 'presentationAttempt.researchGroup.students');

        if ($submission->evaluationFormVersion->applicablePresentationModes->first()?->code === 'TITLE_PROPOSAL'
            || $submission->evaluationFormVersion->isTechPitch()) {
            return 0;
        }

        $scored = $submission->studentScores->whereNotNull('score')->pluck('student_id');

        return $submission->presentationAttempt->researchGroup->students
            ->reject(fn ($student) => $scored->contains($student->id))
            ->count();
    }

    /**
     * Whether the panelist still owes a pick in the sheet's Remarks column
     * (evaluation_submissions.presentation_outcome_id) — user-directed
     * 2026-09-13: a verdict is required before submitting, alongside the
     * existing every-rating-scored rule. A form version with no outcomes
     * configured has nothing to pick, so it never blocks. Shared by
     * submit() and the tablet's own pre-emptive Submit-button disable, the
     * same way countMissingScores() already is.
     */
    public function outcomeMissing(EvaluationSubmission $submission): bool
    {
        if ($this->isAutoScored($submission)) {
            return false;
        }

        $submission->loadMissing('evaluationFormVersion.presentationOutcomes');

        return $submission->evaluationFormVersion->presentationOutcomes->isNotEmpty()
            && $submission->presentation_outcome_id === null;
    }

    /**
     * Number of (criterion, title) pairs that still have no score — 0 means
     * the submission is complete and may be submitted. Title Proposal mode
     * requires one score per leaf criterion per the group's actual
     * registered proposed title; Standard mode requires one per leaf
     * criterion.
     */
    public function countMissingScores(EvaluationSubmission $submission): int
    {
        $submission->loadMissing(
            'evaluationScores',
            'evaluationFormVersion.applicablePresentationModes',
            'evaluationFormVersion.evaluationCriteria.criterionScope',
            'presentationAttempt.researchGroup.proposedTitles'
        );

        $leafCriterionIds = $submission->evaluationFormVersion->evaluationCriteria
            ->whereNotNull('parent_criterion_id')
            ->pluck('id');

        $isTitleProposal = $submission->evaluationFormVersion->applicablePresentationModes->first()?->code === 'TITLE_PROPOSAL';
        if ($submission->evaluationFormVersion->isTechPitch()) {
            $leafCriterionIds = $submission->evaluationFormVersion->evaluationCriteria
                ->whereNotNull('parent_criterion_id')
                ->filter(fn ($criterion) => in_array($criterion->criterionScope?->code, ['GROUP', 'PRESENTER'], true))
                ->pluck('id');
        }

        $titleIds = $isTitleProposal
            ? $submission->presentationAttempt->researchGroup->proposedTitles->pluck('id')
            : collect([null]);

        $required = 0;
        $have = 0;

        foreach ($titleIds as $titleId) {
            foreach ($leafCriterionIds as $criterionId) {
                $required++;

                if ($submission->evaluationScores->contains(fn ($s) => $s->evaluation_criterion_id === $criterionId && $s->proposed_title_id === $titleId)) {
                    $have++;
                }
            }
        }

        return $required - $have;
    }

    /**
     * Gates PresentationControlService::complete() — user-directed
     * 2026-08-18: every connected panelist must submit their own evaluation
     * before the Lead can mark the presentation complete. False when no
     * submissions exist at all (Start should always have created at least
     * one, but an attempt with nothing to submit is not "all submitted").
     */
    /**
     * The attempt's official outcome. Standard mode (user-directed
     * 2026-10-13): the Group Grade — the average weighted total of every
     * submitted sheet, the same figure Reports shows — run through the
     * grading rubric. Title Proposal keeps the Chair's own pick
     * (leadOutcomeFor()). Null when nothing has been submitted.
     */
    public function officialOutcomeFor(PresentationAttempt $attempt): ?int
    {
        $submitted = EvaluationSubmission::where('presentation_attempt_id', $attempt->id)
            ->whereHas('submissionStatus', fn ($query) => $query->whereIn('code', ['SUBMITTED', 'FINALIZED']))
            ->with('evaluationFormVersion.applicablePresentationModes')
            ->get();

        if ($submitted->isEmpty()) {
            return null;
        }

        if (! $this->isAutoScored($submitted->first())) {
            return $this->leadOutcomeFor($attempt);
        }

        $grades = $submitted->pluck('weighted_total_score')->filter(fn ($value) => $value !== null);

        return $grades->isEmpty() ? null : PresentationOutcome::idForGrade(round($grades->avg(), 2));
    }

    /**
     * Title Proposal only now — see officialOutcomeFor().
     *
     * The attempt's official outcome, taken from the Lead/Chair panelist's
     * own submitted verdict — user-directed 2026-09-13, chosen over a
     * majority vote or an admin-recorded consolidation. Every panelist must
     * already pick a remark before submit() lets their sheet through
     * (outcomeMissing()), so by the time complete() runs the Lead's pick is
     * always present; this just promotes it to
     * presentation_attempts.final_outcome_id, which is what the whole
     * pass/re-defense/failed split downstream branches on.
     *
     * Lead is attempt_panel_assignments.is_lead (§2.7.4), ignoring a
     * REPLACED/WITHDRAWN row so a swapped-out panelist's superseded
     * designation can't still decide the verdict — the same filter
     * ReportController::evaluationSheet() uses for its sign-off labels.
     * Returns null when there is no live Lead designation or the Lead filed
     * no sheet: the attempt still completes, it just carries no official
     * outcome until an Admin records one.
     */
    public function leadOutcomeFor(PresentationAttempt $attempt): ?int
    {
        $attempt->loadMissing('attemptPanelAssignments.assignmentStatus', 'evaluationSubmissions');

        $leadIds = $attempt->attemptPanelAssignments
            ->reject(fn ($a) => in_array($a->assignmentStatus?->code, ['REPLACED', 'WITHDRAWN'], true))
            ->where('is_lead', true)
            ->pluck('panelist_user_id');

        if ($leadIds->isEmpty()) {
            return null;
        }

        return $attempt->evaluationSubmissions
            ->whereIn('panelist_user_id', $leadIds)
            ->firstWhere('presentation_outcome_id', '!=', null)
            ?->presentation_outcome_id;
    }

    /**
     * An Admin's correction of a sheet a panelist already submitted
     * (user-directed 2026-10-13) — the one path allowed past
     * blockedByStatus(). Replaces every rating, the individual raw scores,
     * the remark and the comments in one go, under the same completeness
     * rules as submit(), then recomputes the totals. The sheet stays
     * SUBMITTED with its original submitted_at.
     *
     * $scores is keyed "criterionId:proposedTitleId" ("…:0" in Standard
     * mode), $studentScores by student id (every researcher needs one).
     *
     * When the sheet is the Chair's and the attempt is complete, its remark
     * is the attempt's official outcome (leadOutcomeFor()), so a changed
     * remark is carried onto presentation_attempts.final_outcome_id. That is
     * refused once a follow-up attempt exists: the re-defense it created
     * would no longer match the verdict.
     */
    public function adminEdit(EvaluationSubmission $submission, array $scores, array $studentScores, ?int $outcomeId, ?string $remarks, int $adminUserId): array
    {
        $submission->loadMissing(
            'submissionStatus',
            'evaluationFormVersion.evaluationCriteria.criterionScope',
            'evaluationFormVersion.evaluationCriteria.childCriteria.criterionScope',
            'evaluationFormVersion.presentationOutcomes',
            'evaluationFormVersion.applicablePresentationModes',
            'presentationAttempt.researchGroup.students',
            'presentationAttempt.researchGroup.proposedTitles',
            'presentationAttempt.presentationStatus',
        );

        if (! in_array($submission->submissionStatus?->code, ['SUBMITTED', 'FINALIZED'], true)) {
            return $this->failure('Only a submitted evaluation can be edited here.');
        }

        $version = $submission->evaluationFormVersion;
        $attempt = $submission->presentationAttempt;
        $group = $attempt->researchGroup;
        $isTitleProposal = $version->applicablePresentationModes->first()?->code === 'TITLE_PROPOSAL';
        $isTechPitch = $version->isTechPitch();

        if ($isTechPitch && ! $this->hasCompleteTechPitchRubrics($version)) {
            return $this->failure('Both Presenter and Innovative Pitch rubrics need at least one rated criterion.');
        }

        $leafCriteria = $version->evaluationCriteria->whereNotNull('parent_criterion_id');
        if ($isTechPitch) {
            $leafCriteria = $leafCriteria->filter(fn ($criterion) => in_array($criterion->criterionScope?->code, ['GROUP', 'PRESENTER'], true));
        }
        $leafIds = $leafCriteria->pluck('id');
        $titleIds = $isTitleProposal ? $group->proposedTitles->pluck('id') : collect([null]);

        $rows = [];

        foreach ($titleIds as $titleId) {
            foreach ($leafIds as $criterionId) {
                $value = $scores[$criterionId . ':' . ($titleId ?? 0)] ?? null;

                if ($value === null || $value === '') {
                    return $this->failure('Every item needs a rating.');
                }

                if (! is_numeric($value) || $value < $version->scale_min || $value > $version->scale_max) {
                    return $this->failure("Rating must be between {$version->scale_min} and {$version->scale_max}.");
                }

                $rows[] = [$criterionId, $titleId, (float) $value];
            }
        }

        $autoScored = ! $isTitleProposal;
        $outcomes = $version->presentationOutcomes;

        // Standard mode: the remark is recomputed from the new score below.
        if (! $autoScored && $outcomes->isNotEmpty() && ! $outcomes->contains('id', $outcomeId)) {
            return $this->failure('Select a remark.');
        }

        if (! $autoScored && $outcomes->isEmpty()) {
            $outcomeId = null;
        }

        $individual = [];

        if (! $isTitleProposal && ! $isTechPitch) {
            foreach ($group->students as $student) {
                $value = $studentScores[$student->id] ?? null;

                if ($value === null || $value === '') {
                    return $this->failure('Every researcher needs an individual grade.');
                }

                if (! is_numeric($value) || $value < 0 || $value > 100) {
                    return $this->failure('Individual raw score must be between 0 and 100.');
                }

                $individual[$student->id] = (float) $value;
            }
        }

        // Does this sheet decide the attempt's official outcome? In Standard
        // mode every sheet does (it moves the Group Grade); that case is
        // settled inside the transaction, once the new total exists.
        $carriesOutcome = false;

        if (! $autoScored && $attempt->presentationStatus?->code === 'COMPLETED') {
            $attempt->loadMissing('attemptPanelAssignments.assignmentStatus');
            $carriesOutcome = $attempt->attemptPanelAssignments
                ->reject(fn ($a) => in_array($a->assignmentStatus?->code, ['REPLACED', 'WITHDRAWN'], true))
                ->where('is_lead', true)
                ->contains('panelist_user_id', $submission->panelist_user_id);
        }

        if ($carriesOutcome
            && (int) $outcomeId !== (int) $attempt->final_outcome_id
            && $attempt->nextAttempts()->exists()) {
            return $this->failure("{$group->group_reference} already has a follow-up attempt, so the Chair's remark can no longer change.");
        }

        try {
            DB::transaction(function () use ($submission, $rows, $individual, $outcomeId, $remarks, $carriesOutcome, $autoScored, $attempt, $group, $adminUserId) {
                EvaluationScore::where('evaluation_submission_id', $submission->id)->delete();

                foreach ($rows as [$criterionId, $titleId, $value]) {
                    EvaluationScore::create([
                        'evaluation_submission_id' => $submission->id,
                        'evaluation_criterion_id' => $criterionId,
                        'proposed_title_id' => $titleId,
                        'score' => $value,
                    ]);
                }

                foreach ($individual as $studentId => $value) {
                    EvaluationSubmissionStudentScore::updateOrCreate(
                        ['evaluation_submission_id' => $submission->id, 'student_id' => $studentId],
                        ['score' => $value]
                    );
                }

                $submission->update([
                    'presentation_outcome_id' => $outcomeId,
                    'remarks' => $remarks !== null && trim($remarks) !== '' ? $remarks : null,
                    'reopened_by' => $adminUserId,
                    'reopened_at' => now(),
                ]);

                $submission->unsetRelation('evaluationScores');
                $totals = $this->recomputeTotals($submission);

                if ($carriesOutcome) {
                    $attempt->update(['final_outcome_id' => $outcomeId]);
                }

                if ($autoScored) {
                    $submission->update(['presentation_outcome_id' => PresentationOutcome::idForGrade($totals['weighted'])]);

                    if ($attempt->presentationStatus?->code === 'COMPLETED') {
                        $official = $this->officialOutcomeFor($attempt);

                        if ((int) $official !== (int) $attempt->final_outcome_id && $attempt->nextAttempts()->exists()) {
                            throw new \RuntimeException("{$group->group_reference} already has a follow-up attempt, so this change can't alter its outcome.");
                        }

                        $attempt->update(['final_outcome_id' => $official]);
                    }
                }
            });
        } catch (\RuntimeException $e) {
            return $this->failure($e->getMessage());
        }

        return ['ok' => true];
    }

    public function allSubmitted(PresentationAttempt $attempt): bool
    {
        $submissions = EvaluationSubmission::where('presentation_attempt_id', $attempt->id)
            ->with('submissionStatus')
            ->get();

        if ($submissions->isEmpty()) {
            return false;
        }

        return $submissions->every(fn ($submission) => in_array($submission->submissionStatus?->code, ['SUBMITTED', 'FINALIZED'], true));
    }

    /**
     * True once at least one panelist has genuinely filed a sheet against
     * this attempt — a DRAFT row left behind by a started-then-deferred
     * presentation doesn't count. Gates both
     * PresentationAttemptAdminActionService::delete() (a real evaluation
     * can never be deleted out from under its own attempt) and, user-
     * directed 2026-09-17, QueueAdjustmentService::defer() (a group can no
     * longer be sent back to the queue once one of its assigned panel has
     * already scored it).
     */
    public function hasRealSubmission(PresentationAttempt $attempt): bool
    {
        return EvaluationSubmission::where('presentation_attempt_id', $attempt->id)
            ->whereHas('submissionStatus', fn ($query) => $query->whereIn('code', ['SUBMITTED', 'FINALIZED', 'INVALIDATED']))
            ->exists();
    }

    /**
     * Standard and Tech Pitch submissions persist their group-rubric score.
     * Tech Pitch also persists a separate presenter-rubric score; neither is
     * blended with the other. Title Proposal remains per-title and has no
     * single persisted total.
     */
    private function recomputeTotals(EvaluationSubmission $submission): array
    {
        $submission->loadMissing('evaluationScores', 'evaluationFormVersion.applicablePresentationModes', 'evaluationFormVersion.sections.criterionScope', 'evaluationFormVersion.sections.childCriteria');
        $version = $submission->evaluationFormVersion;
        $isTitleProposal = $version->applicablePresentationModes->first()?->code === 'TITLE_PROPOSAL';

        if ($isTitleProposal) {
            $submission->update(['raw_total_score' => null, 'weighted_total_score' => null, 'weighted_presenter_score' => null]);

            return ['raw' => null, 'weighted' => null, 'presenter' => null];
        }

        $scoresByCriterion = $submission->evaluationScores->keyBy('evaluation_criterion_id');
        $rawTotal = 0.0;
        $weightedTotal = 0.0;
        $weightedPresenter = 0.0;

        foreach ($version->sections as $section) {
            $itemScores = $section->childCriteria
                ->map(fn ($item) => $scoresByCriterion->get($item->id)?->score)
                ->filter(fn ($score) => $score !== null);

            if ($itemScores->isEmpty()) {
                continue;
            }

            $scopeCode = $section->criterionScope?->code;
            if (! $version->isTechPitch() || $scopeCode === 'GROUP') {
                $rawTotal += $itemScores->sum();
            }
            $sectionAverage = $itemScores->avg();
            $sectionPercent = $version->scale_max > 0 ? ($sectionAverage / $version->scale_max) * 100 : 0;
            if ($version->isTechPitch() && $scopeCode === 'PRESENTER') {
                $weightedPresenter += $sectionPercent * ((float) ($section->weight ?? 0) / 100);
            } else {
                $weightedTotal += $sectionPercent * ((float) ($section->weight ?? 0) / 100);
            }
        }

        $weighted = round($weightedTotal, 2);
        $presenter = $version->isTechPitch() ? round($weightedPresenter, 2) : null;
        $submission->update([
            'raw_total_score' => round($rawTotal, 2),
            'weighted_total_score' => $weighted,
            'weighted_presenter_score' => $presenter,
        ]);

        return ['raw' => round($rawTotal, 2), 'weighted' => $weighted, 'presenter' => $presenter];
    }

    private function hasCompleteTechPitchRubrics(EvaluationFormVersion $version): bool
    {
        $sections = $version->evaluationCriteria->whereNull('parent_criterion_id');

        foreach (['GROUP', 'PRESENTER'] as $scopeCode) {
            $hasRatedCriterion = $sections
                ->filter(fn ($section) => $section->criterionScope?->code === $scopeCode)
                ->contains(fn ($section) => $section->childCriteria->isNotEmpty());

            if (! $hasRatedCriterion) {
                return false;
            }
        }

        return true;
    }

    private function blockedByStatus(EvaluationSubmission $submission): ?string
    {
        $submission->loadMissing('submissionStatus');
        $code = $submission->submissionStatus?->code;

        if (in_array($code, ['SUBMITTED', 'FINALIZED', 'INVALIDATED'], true)) {
            return 'This evaluation has already been submitted.';
        }

        return null;
    }

    private function failure(string $message): array
    {
        return ['ok' => false, 'error' => $message];
    }
}
