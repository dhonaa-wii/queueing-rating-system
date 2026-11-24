<?php

namespace Tests\Unit;

use App\Models\EvaluationFormVersion;
use App\Models\EvaluationSubmission;
use App\Services\GradeReportService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class TechPitchScoreTest extends TestCase
{
    public function test_standard_final_score_retains_the_existing_weighting(): void
    {
        $this->assertSame(87.5, EvaluationSubmission::standardFinalScore(90, 86.43));
    }

    public function test_standard_final_score_requires_both_scores(): void
    {
        $this->assertNull(EvaluationSubmission::standardFinalScore(null, 86.43));
        $this->assertNull(EvaluationSubmission::standardFinalScore(90, null));
    }

    public function test_tech_pitch_is_a_presentation_mode_and_sheet_type(): void
    {
        $version = new EvaluationFormVersion(['sheet_type' => EvaluationFormVersion::SHEET_TECH_PITCH]);

        $this->assertTrue($version->isTechPitch());
    }

    public function test_tech_pitch_exports_both_grades_without_a_blended_total(): void
    {
        $paymentType = (object) ['id' => 9, 'name' => 'Registration Fee'];
        $columns = GradeReportService::optionalExportColumns(new Collection([$paymentType]), true);

        $this->assertSame([
            'group_grade' => 'Pitch Grade',
            'presenter_grade' => 'Presenter Grade',
        ], $columns);
        $this->assertArrayNotHasKey('total', $columns);
        $this->assertArrayNotHasKey('individual_avg', $columns);
        $this->assertArrayNotHasKey('pay_9', $columns);
    }
}
