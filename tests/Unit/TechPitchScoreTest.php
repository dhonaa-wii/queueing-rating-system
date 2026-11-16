<?php

namespace Tests\Unit;

use App\Models\EvaluationSubmission;
use App\Models\EvaluationFormVersion;
use PHPUnit\Framework\TestCase;

class TechPitchScoreTest extends TestCase
{
    public function test_it_calculates_the_tech_pitch_final_score_from_raw_and_criteria_scores(): void
    {
        $this->assertSame(87.5, EvaluationSubmission::individualAndCriteriaFinalScore(90, 86.43));
    }

    public function test_it_requires_both_scores_to_calculate_the_tech_pitch_final_score(): void
    {
        $this->assertNull(EvaluationSubmission::individualAndCriteriaFinalScore(null, 86.43));
        $this->assertNull(EvaluationSubmission::individualAndCriteriaFinalScore(90, null));
    }

    public function test_tech_pitch_is_a_sheet_type_not_a_presentation_mode(): void
    {
        $version = new EvaluationFormVersion(['sheet_type' => EvaluationFormVersion::SHEET_TECH_PITCH]);

        $this->assertTrue($version->isTechPitch());
    }
}
