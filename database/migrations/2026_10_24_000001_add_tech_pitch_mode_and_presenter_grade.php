<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('presentation_modes')->updateOrInsert(
            ['code' => 'TECH_PITCH'],
            ['name' => 'Tech Pitch']
        );

        $techPitchModeId = DB::table('presentation_modes')->where('code', 'TECH_PITCH')->value('id');
        $standardModeId = DB::table('presentation_modes')->where('code', 'STANDARD')->value('id');

        if ($standardModeId !== null) {
            $techPitchVersionIds = DB::table('evaluation_form_versions')
                ->where('sheet_type', 'TECH_PITCH')
                ->pluck('id');

            foreach ($techPitchVersionIds as $versionId) {
                DB::table('evaluation_form_version_presentation_modes')->updateOrInsert(
                    ['evaluation_form_version_id' => $versionId, 'presentation_mode_id' => $techPitchModeId]
                );
                DB::table('evaluation_form_version_presentation_modes')
                    ->where('evaluation_form_version_id', $versionId)
                    ->where('presentation_mode_id', $standardModeId)
                    ->delete();
            }
        }

        DB::table('criterion_scopes')->updateOrInsert(
            ['code' => 'PRESENTER'],
            ['name' => 'Presenter']
        );

        Schema::table('evaluation_submissions', function (Blueprint $table) {
            $table->decimal('weighted_presenter_score', 8, 2)->nullable()->after('weighted_total_score');
        });
    }

    public function down(): void
    {
        Schema::table('evaluation_submissions', function (Blueprint $table) {
            $table->dropColumn('weighted_presenter_score');
        });

        $techPitchModeId = DB::table('presentation_modes')->where('code', 'TECH_PITCH')->value('id');
        if ($techPitchModeId !== null) {
            DB::table('evaluation_form_version_presentation_modes')
                ->where('presentation_mode_id', $techPitchModeId)
                ->delete();
        }
        $standardModeId = DB::table('presentation_modes')->where('code', 'STANDARD')->value('id');
        if ($standardModeId !== null) {
            $techPitchVersionIds = DB::table('evaluation_form_versions')
                ->where('sheet_type', 'TECH_PITCH')
                ->pluck('id');

            foreach ($techPitchVersionIds as $versionId) {
                DB::table('evaluation_form_version_presentation_modes')->updateOrInsert(
                    ['evaluation_form_version_id' => $versionId, 'presentation_mode_id' => $standardModeId]
                );
            }
        }
        DB::table('criterion_scopes')->where('code', 'PRESENTER')->delete();
        DB::table('presentation_modes')->where('code', 'TECH_PITCH')->delete();
    }
};
