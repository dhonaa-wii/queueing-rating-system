<?php

namespace App\Services;

use App\Models\EvaluationLetterhead;
use App\Models\PresentationCategory;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * PDF export of the Generated Grades table (user-directed 2026-09-25): the
 * same rows and filters as the page and the Excel export, minus the
 * Evaluation column (a View button, nothing to print), under the college's
 * letterhead, with a muted centered "ARPQRS · college · academic year" line
 * repeated at the foot of every page. Also renders the recommendations
 * summary, which shares that letterhead/footer chrome.
 */
class GradePdfExporter
{
    public function renderTrackTitles(string $track, Collection $rows, ?EvaluationLetterhead $letterhead, bool $public = false): string
    {
        return $this->toPdf(view('admin.reports.track-titles-pdf', [
            'track' => $track, 'rows' => $rows, 'letterhead' => $letterhead, 'public' => $public,
        ])->render(), 'portrait');
    }

    private const LOGO_TYPES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
        'webp' => 'image/webp',
    ];

    /**
     * $columns are the optional columns picked in the export modal
     * (GradeReportService::optionalExportColumns() keys, null = all); each
     * payment type is its own `pay_{id}` column. Name, Section and Track are
     * always printed. Wide tables go landscape so columns don't get squeezed.
     */
    public function render(
        PresentationCategory $category,
        Collection $rows,
        ?string $filterLabel,
        Collection $paymentTypes,
        ?EvaluationLetterhead $letterhead,
        ?array $columns = null,
    ): string {
        $showLetterhead = $letterhead && $letterhead->hasContent();
        $category->loadMissing('presentationMode');
        $isTechPitch = $category->presentationMode?->code === 'TECH_PITCH';
        $optional = GradeReportService::optionalExportColumns($paymentTypes, $isTechPitch);
        $columns ??= array_keys($optional);

        $html = view('admin.reports.grades-pdf', [
            'columns' => $columns,
            'columnLabels' => $optional,
            'category' => $category,
            'isTechPitch' => $isTechPitch,
            'rows' => $rows,
            'filterLabel' => $filterLabel,
            'paymentTypes' => $paymentTypes,
            'letterhead' => $showLetterhead ? $letterhead : null,
            'logo' => $showLetterhead ? $this->logoDataUri($letterhead->logo_path) : null,
            'secondaryLogo' => $showLetterhead ? $this->logoDataUri($letterhead->secondary_logo_path) : null,
            'footerText' => $this->footerText($category),
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->render();

        // Name, Section and Track plus the picked columns; past eight it goes landscape.
        return $this->toPdf($html, 3 + count($columns) > 8 ? 'landscape' : 'portrait');
    }

    /**
     * The recommendations & comments summary (one row per completed group, in
     * presentation order) under the same letterhead and footer.
     */
    public function renderRecommendations(
        PresentationCategory $category,
        Collection $rows,
        ?EvaluationLetterhead $letterhead,
    ): string {
        $showLetterhead = $letterhead && $letterhead->hasContent();

        $html = view('admin.reports.recommendations-pdf', [
            'heading' => $category->name,
            'subheading' => ($category->academicYear->name ?? '—') . ' · ' . ($category->semester->name ?? '—') . ' · ' . ($category->college->name ?? '—'),
            'showCategory' => false,
            'rows' => $rows,
            'letterhead' => $showLetterhead ? $letterhead : null,
            'logo' => $showLetterhead ? $this->logoDataUri($letterhead->logo_path) : null,
            'secondaryLogo' => $showLetterhead ? $this->logoDataUri($letterhead->secondary_logo_path) : null,
            'footerText' => $this->footerText($category),
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->render();

        return $this->toPdf($html, 'portrait');
    }

    /**
     * The same summary for a panelist's advisees (My Advisees) — rows may
     * span several categories, so each row names its category, and the
     * letterhead/footer are the panelist's own college.
     */
    public function renderAdviseeRecommendations(
        string $panelistName,
        ?string $collegeName,
        Collection $rows,
        ?EvaluationLetterhead $letterhead,
    ): string {
        $showLetterhead = $letterhead && $letterhead->hasContent();

        $html = view('admin.reports.recommendations-pdf', [
            'heading' => 'My Advisees',
            'subheading' => 'Technical Adviser: ' . $panelistName,
            'showCategory' => true,
            'rows' => $rows,
            'letterhead' => $showLetterhead ? $letterhead : null,
            'logo' => $showLetterhead ? $this->logoDataUri($letterhead->logo_path) : null,
            'secondaryLogo' => $showLetterhead ? $this->logoDataUri($letterhead->secondary_logo_path) : null,
            'footerText' => implode(' · ', array_filter(['ARPQRS', $collegeName])),
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->render();

        return $this->toPdf($html, 'portrait');
    }

    /**
     * One group's Recommendation Form (RecommendationSummaryService::form()),
     * laid out like the printed paper. The same view is served as HTML for
     * the Print button, so print and PDF match.
     */
    public function renderRecommendationForm(object $form, ?EvaluationLetterhead $letterhead): string
    {
        return $this->toPdf(view('admin.reports.recommendation-form', [
            'form' => $form,
            'letterhead' => $letterhead && $letterhead->hasContent() ? $letterhead : null,
        ])->render(), 'portrait');
    }

    /**
     * The top-5 list behind a Best card — $type is 'groups' (by Group Grade)
     * or 'presenters' (by Individual Grade Avg.), $rows already ranked by
     * GradeReportService.
     */
    public function renderTop(
        PresentationCategory $category,
        string $type,
        Collection $rows,
        ?EvaluationLetterhead $letterhead,
        string $filterLabel = '',
    ): string {
        $showLetterhead = $letterhead && $letterhead->hasContent();
        $category->loadMissing('presentationMode');

        $html = view('admin.reports.top-pdf', [
            'category' => $category,
            'isTechPitch' => $category->presentationMode?->code === 'TECH_PITCH',
            'type' => $type,
            'rows' => $rows,
            'filterLabel' => $filterLabel,
            'letterhead' => $showLetterhead ? $letterhead : null,
            'logo' => $showLetterhead ? $this->logoDataUri($letterhead->logo_path) : null,
            'secondaryLogo' => $showLetterhead ? $this->logoDataUri($letterhead->secondary_logo_path) : null,
            'footerText' => $this->footerText($category),
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->render();

        return $this->toPdf($html, 'portrait');
    }

    /**
     * The Panel Participation Summary (see PanelParticipationService::sheet()) under
     * the same letterhead and footer.
     */
    public function renderPanelParticipation(
        PresentationCategory $category,
        object $sheet,
        ?EvaluationLetterhead $letterhead,
    ): string {
        $showLetterhead = $letterhead && $letterhead->hasContent();

        $html = view('admin.reports.panel-participation-pdf', [
            'category' => $category,
            'sheet' => $sheet,
            'letterhead' => $showLetterhead ? $letterhead : null,
            'logo' => $showLetterhead ? $this->logoDataUri($letterhead->logo_path) : null,
            'secondaryLogo' => $showLetterhead ? $this->logoDataUri($letterhead->secondary_logo_path) : null,
            'footerText' => $this->footerText($category),
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->render();

        return $this->toPdf($html, 'portrait');
    }

    /**
     * Every submitted evaluation sheet one completed attempt's panel filed, one
     * per page, each under its own form's letterhead setting, with the same
     * footer as the other exports. $attempt must already carry the relations
     * ReportController::loadSheetAttempt() loads.
     */
    public function renderEvaluationSheets(
        PresentationCategory $category,
        \App\Models\PresentationAttempt $attempt,
        Collection $submissions,
        Collection $leadPanelistIds,
        ?EvaluationLetterhead $letterhead,
    ): string {
        $showLetterhead = $letterhead && $letterhead->hasContent();

        $html = view('admin.reports.evaluation-sheets-pdf', [
            'attempt' => $attempt,
            'submissions' => $submissions,
            'leadPanelistIds' => $leadPanelistIds,
            'letterhead' => $showLetterhead ? $letterhead : null,
            'logo' => $showLetterhead ? $this->logoDataUri($letterhead->logo_path) : null,
            'secondaryLogo' => $showLetterhead ? $this->logoDataUri($letterhead->secondary_logo_path) : null,
            'footerText' => $this->footerText($category),
            'generatedAt' => now()->format('M j, Y g:i A'),
        ])->render();

        return $this->toPdf($html, 'portrait');
    }

    private function toPdf(string $html, string $orientation): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('A4', $orientation);
        $dompdf->loadHtml($html);
        $dompdf->render();

        return $dompdf->output();
    }

    /** "ARPQRS · College of … · 2025-2026" — whichever parts exist. */
    /** Also printed at the foot of Event Control's room schedule. */
    public static function footerText(PresentationCategory $category): string
    {
        return implode(' · ', array_filter([
            'ARPQRS',
            $category->college->name ?? null,
            $category->academicYear->name ?? null,
        ]));
    }

    /**
     * Inlined as a data URI: Dompdf has no way to fetch a `/storage/...` URL
     * with remote access off, and reading the file directly is what keeps it
     * off.
     */
    private function logoDataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $type = self::LOGO_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;

        return $type
            ? 'data:' . $type . ';base64,' . base64_encode(Storage::disk('public')->get($path))
            : null;
    }
}
