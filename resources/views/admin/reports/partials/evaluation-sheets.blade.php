{{--
    Expects: $attempt (with researchGroup.{students,proposedTitles}),
    $submissions (submitted/finalized only, with panelist.profile,
    submissionStatus, evaluationScores, studentScores,
    evaluationFormVersion.{evaluationForm,scaleLabels,presentationOutcomes,
    applicablePresentationModes,evaluationCriteria.childCriteria}),
    $letterhead, $leadPanelistIds, $pdfUrl (optional — the Export to PDF link;
    the PDF holds every sheet for the attempt, not just the one on screen),
    $editUrl (optional, Admin only — closure submission => edit-form URL;
    when set each sheet gets an Edit button, see evaluation-sheet-edit).
    admin/reports/evaluation-sheets-pdf.blade.php is the Dompdf twin of this
    markup — change one, check the other.

    Each submission is wrapped in its own [data-sheet-page] — the modal in
    grades.blade.php shows one at a time and pages between them, since a
    group is normally evaluated by every panelist on its panel. Each page
    carries its own pager (position, bounds and all), so the modal's JS only
    has to toggle visibility — nothing to keep in sync client-side.

    Read-only rendering of the sheets a panel actually filed for one
    completed attempt, served as an HTML fragment into the Generated Grades
    table's View modal. Same "paper" shape as the room-session live panel
    and the Evaluation Library builder — the criteria table itself is the
    very same partial the tablet renders (with $readOnly = true), so the
    three can't drift apart.
--}}
@forelse ($submissions as $submission)
    @php
        $version = $submission->evaluationFormVersion;
        $sections = $version->evaluationCriteria->whereNull('parent_criterion_id')->sortBy('sort_order')->values();
        $isTitleProposal = $version->applicablePresentationModes->first()?->code === 'TITLE_PROPOSAL';
        $isTechPitch = $version->isTechPitch();

        $researchGroup = $attempt->researchGroup;
        $students = $researchGroup->students->sortByDesc('is_leader')->values();
        $proposedTitles = $isTitleProposal ? $researchGroup->proposedTitles->sortBy('sort_order')->values() : collect();
        $adviserName = trim((string) $researchGroup->technical_adviser_name);

        $scoreLookup = $submission->evaluationScores->keyBy(fn ($s) => $s->evaluation_criterion_id . ':' . ($s->proposed_title_id ?? '0'));
        $studentScoreLookup = $submission->studentScores->keyBy('student_id');
        $panelName = trim(($submission->panelist->profile->first_name ?? '') . ' ' . ($submission->panelist->profile->last_name ?? ''))
            ?: ($submission->panelist->username ?? '—');
        $liveSeats = $attempt->attemptPanelAssignments
            ->reject(fn ($a) => in_array($a->assignmentStatus?->code, ['REPLACED', 'WITHDRAWN'], true))
            ->where('assignmentKind.code', 'ASSIGNED_PANELIST');
        $seatMemberNumbers = \App\Models\AttemptPanelAssignment::memberNumbers($liveSeats);
        $submitterSeat = $liveSeats->firstWhere('panelist_user_id', $submission->panelist_user_id);
        $panelIsLead = $leadPanelistIds->contains($submission->panelist_user_id);
        $panelRoleLabel = $panelIsLead
            ? 'Chair'
            : ($submitterSeat && isset($seatMemberNumbers[$submitterSeat->id]) ? 'Member ' . $seatMemberNumbers[$submitterSeat->id] : 'Member');
    @endphp

    <div data-sheet-page {{ $loop->first ? '' : 'hidden' }}>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div class="sheet-pager">
            <button type="button" class="sheet-pager-btn" data-sheet-prev @disabled($loop->first) aria-label="Previous evaluation sheet">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m11 17-5-5 5-5"></path><path d="m18 17-5-5 5-5"></path></svg>
            </button>
            <span class="sheet-pager-count">{{ $loop->iteration }} / {{ $submissions->count() }}</span>
            <button type="button" class="sheet-pager-btn" data-sheet-next @disabled($loop->last) aria-label="Next evaluation sheet">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m13 17 5-5-5-5"></path><path d="m6 17 5-5-5-5"></path></svg>
            </button>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @isset($editUrl)
                <button type="button" class="btn btn-sm btn-brand" data-sheet-edit data-url="{{ $editUrl($submission) }}"><x-icon name="edit" /> Edit</button>
            @endisset
            @isset($pdfUrl)
                <a href="{{ $pdfUrl }}" class="btn btn-sm btn-outline-brand"><x-icon name="file-text" /> Export to PDF</a>
            @endisset
        </div>
    </div>

    <div class="eval-paper">
        <span class="badge badge-success-tint eval-paper-submitted">
            {{ $submission->submissionStatus?->name ?? 'Submitted' }}{{ $submission->submitted_at ? ' · ' . $submission->submitted_at->format('M j, Y g:i A') : '' }}
        </span>

        @if ($version->show_letterhead && $letterhead && $letterhead->hasContent())
        @include('partials.evaluation-letterhead', ['letterhead' => $letterhead])
    @endif

        <div class="eval-title-wrap">
            <h3 class="eval-title-static">{{ $version->evaluationForm->name }}</h3>
        </div>

        @unless ($isTitleProposal)
            <table class="eval-paper-info-table">
                <tr>
                    <td class="eval-info-label">Capstone Title:</td>
                    <td class="eval-info-value">{{ $researchGroup->current_project_title ?? '—' }}</td>
                </tr>
            </table>
        @endunless

        <table class="eval-paper-researchers-table">
            <thead>
                <tr>
                    <th>Researchers</th>
                    @unless ($isTitleProposal)
                        <th>{{ $isTechPitch ? 'Presenter Grade' : 'Individual (Raw Score)' }}</th>
                    @endunless
                    @unless ($isTechPitch)
                        <th>Remarks</th>
                    @endunless
                </tr>
            </thead>
            <tbody>
                @forelse ($students as $student)
                    @php $studentScore = $studentScoreLookup->get($student->id)?->score; @endphp
                    <tr>
                        <td>{{ $loop->iteration }}. {{ $student->full_name }}{{ $student->is_leader ? ($isTechPitch ? ' (Presenter)' : ' (Leader)') : '' }}</td>
                        @if ($isTechPitch)
                            <td class="eval-info-value">{{ $student->is_leader && $submission->weighted_presenter_score !== null ? number_format($submission->weighted_presenter_score, 2).' / 100' : '' }}</td>
                        @elseif (! $isTitleProposal)
                            <td class="eval-info-value">
                                {{ $studentScore !== null ? rtrim(rtrim(number_format($studentScore, 2), '0'), '.') : '—' }}
                            </td>
                        @elseif ($loop->first)
                            <td class="eval-remarks-cell" rowspan="{{ max($students->count(), 1) + ($adviserName !== '' ? 1 : 0) }}">
                                @forelse ($version->presentationOutcomes as $outcome)
                                    <div class="eval-remark-option">
                                        <span class="eval-checkbox-glyph">{!! $submission->presentation_outcome_id == $outcome->id ? '&#9745;' : '&#9633;' !!}</span> {{ $outcome->name }}
                                    </div>
                                @empty
                                    <span class="text-brand-muted small">—</span>
                                @endforelse
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $isTechPitch || $isTitleProposal ? 2 : 3 }}" class="text-brand-muted">No researchers registered.</td></tr>
                @endforelse
                @include('admin.evaluation-library.partials.paper-adviser-row', [
                    'adviserName' => $adviserName,
                    'isTitleProposal' => $isTitleProposal,
                    'remarksSpanned' => $students->isNotEmpty(),
                    'isTechPitch' => $isTechPitch,
                ])
            </tbody>
        </table>

        @if ($isTitleProposal)
            @foreach ($proposedTitles as $proposedTitle)
                <table class="eval-paper-info-table eval-title-block-header">
                    <tr>
                        <td class="eval-info-label">Proposed Title:</td>
                        <td class="eval-info-value">{{ $proposedTitle->title_text }}</td>
                        <td class="eval-approved-cell">
                            <span class="eval-checkbox-glyph">{!! $proposedTitle->is_approved ? '&#9745;' : '&#9633;' !!}</span> Approved
                        </td>
                    </tr>
                </table>

                @include('room-session.partials.evaluation-criteria-table', [
                    'version' => $version,
                    'sections' => $sections,
                    'scoreLookup' => $scoreLookup,
                    'proposedTitleId' => $proposedTitle->id,
                    'readOnly' => true,
                ])
            @endforeach
        @else
            @if ($isTechPitch)
                @php
                    $presenterSections = $sections->filter(fn ($section) => $section->criterionScope?->code === 'PRESENTER')->values();
                    $pitchSections = $sections->filter(fn ($section) => $section->criterionScope?->code === 'GROUP')->values();
                @endphp
                @include('room-session.partials.evaluation-criteria-table', [
                    'version' => $version, 'sections' => $presenterSections, 'scoreLookup' => $scoreLookup,
                    'proposedTitleId' => null, 'readOnly' => true, 'scopeLabel' => 'Presenter Rating',
                ])
                @include('room-session.partials.evaluation-criteria-table', [
                    'version' => $version, 'sections' => $pitchSections, 'scoreLookup' => $scoreLookup,
                    'proposedTitleId' => null, 'readOnly' => true, 'scopeLabel' => 'Pitch Rating',
                ])
                <div class="eval-paper-footer-box">
                    <strong>Presenter Grade:</strong> {{ $submission->weighted_presenter_score !== null ? number_format($submission->weighted_presenter_score, 2) : '___' }} / 100
                </div>
                <div class="eval-paper-footer-box">
                    <strong>Pitch Grade:</strong> {{ $submission->weighted_total_score !== null ? number_format($submission->weighted_total_score, 2) : '___' }} / 100
                </div>
            @else
                @include('room-session.partials.evaluation-criteria-table', [
                    'version' => $version, 'sections' => $sections, 'scoreLookup' => $scoreLookup,
                    'proposedTitleId' => null, 'readOnly' => true,
                ])
                <div class="eval-paper-footer-box">
                    <strong>Total Score:</strong> {{ $submission->weighted_total_score !== null ? rtrim(rtrim(number_format($submission->weighted_total_score, 2), '0'), '.') : '___' }} / 100
                </div>
            @endif
        @endif

        <div class="eval-paper-footer-box">
            <strong>Comment/s:</strong>
            <div class="eval-paper-comment-lines-readonly">{{ $submission->remarks ?: '—' }}</div>
        </div>

        @include('admin.evaluation-library.partials.paper-signoff', [
            'panelName' => $panelName,
            'panelRoleLabel' => $panelRoleLabel,
        ])

        @include('partials.evaluation-sheet-mark')
    </div>

    {{-- Same pager again under the paper, so the next sheet is one click
         away without scrolling back up (the modal's script handles both). --}}
    @if ($submissions->count() > 1)
        <div class="d-flex justify-content-center mt-3">
            <div class="sheet-pager">
                <button type="button" class="sheet-pager-btn" data-sheet-prev @disabled($loop->first) aria-label="Previous evaluation sheet">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m11 17-5-5 5-5"></path><path d="m18 17-5-5 5-5"></path></svg>
                </button>
                <span class="sheet-pager-count">{{ $loop->iteration }} / {{ $submissions->count() }}</span>
                <button type="button" class="sheet-pager-btn" data-sheet-next @disabled($loop->last) aria-label="Next evaluation sheet">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m13 17 5-5-5-5"></path><path d="m6 17 5-5-5-5"></path></svg>
                </button>
            </div>
        </div>
    @endif
    </div>
@empty
    <p class="text-brand-muted mb-0">No submitted evaluations for this group.</p>
@endforelse
