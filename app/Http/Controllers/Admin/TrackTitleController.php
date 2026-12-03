<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EvaluationLetterhead;
use App\Models\ResearchGroup;
use App\Services\GradePdfExporter;
use App\Services\RecommendationSummaryService;
use App\Support\AdminCollege;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TrackTitleController extends Controller
{
    private function trackedGroups()
    {
        return ResearchGroup::whereHas('category', fn ($q) => $q->forAdminCollege())
            ->join('students as leader', function ($join) {
                $join->on('leader.research_group_id', '=', 'research_groups.id')->where('leader.is_leader', true);
            })
            ->whereRaw("TRIM(leader.research_track_name) <> ''")
            ->where(fn ($q) => $q->whereRaw("TRIM(current_project_title) <> ''")->orWhereHas('proposedTitles'));
    }

    public function search(Request $request)
    {
        $query = $request->validate(['q' => 'nullable|string|max:300'])['q'] ?? '';
        $terms = collect(explode('/', $query))->map(fn ($s) => mb_strtolower(trim($s)))->filter(fn ($s) => $s !== '');
        $tracks = $this->trackedGroups()->selectRaw('TRIM(leader.research_track_name) as track')->distinct()->pluck('track')
            ->unique(fn ($s) => mb_strtolower($s))->filter(fn ($s) => $terms->isEmpty() ||
                $terms->contains(fn ($term) => str_contains(mb_strtolower($s), $term)))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json($tracks->map(fn ($track) => [
            'track' => $track, 'url' => route('admin.dashboard.track-titles', ['track' => $track]),
        ]));
    }

    public function index(Request $request, RecommendationSummaryService $recommendations, GradePdfExporter $exporter)
    {
        $data = $request->validate([
            'track' => 'required|string|max:150', 'pdf' => 'sometimes|in:1',
            'group' => 'required_with:title|integer', 'title' => 'required_with:group|string|max:300',
        ]);
        $track = trim($data['track']);
        $groups = $this->trackedGroups()->whereRaw('LOWER(TRIM(leader.research_track_name)) = LOWER(?)', [$track])
            ->when(isset($data['group']), fn ($q) => $q->where('research_groups.id', $data['group']))
            ->select('research_groups.*')->with(['category', 'students', 'proposedTitles'])->get();
        abort_if($groups->isEmpty(), 404);
        $summaries = $recommendations->rowsForGroups($groups->modelKeys())->groupBy('group_id');
        $rows = collect();
        foreach ($groups as $group) {
            $titles = $group->proposedTitles->pluck('title_text')->prepend($group->current_project_title)
                ->filter(fn ($title) => filled($title))->uniqueStrict();
            foreach ($titles as $title) {
                if (isset($data['title']) && $title !== $data['title']) {
                    continue;
                }
                $attempts = $summaries->get($group->id, collect())->filter(function ($row) use ($group, $title) {
                    if ($title === $group->current_project_title) {
                        return true;
                    }
                    $linked = $group->proposedTitles->where('presentation_attempt_id', $row->attempt_id);
                    return $linked->isEmpty()
                        ? $group->proposedTitles->whereNull('presentation_attempt_id')->contains('title_text', $title)
                        : $linked->contains('title_text', $title);
                });
                $rows->push((object) [
                    'group_id' => $group->id, 'category_name' => $group->category->name,
                    'group_reference' => $group->group_reference, 'project_title' => $title,
                    'registered_at' => $group->registered_at, 'adviser_name' => $group->technical_adviser_name,
                    'students' => $group->students->sortByDesc('is_leader'), 'attempts' => $attempts,
                ]);
            }
        }
        abort_if($rows->isEmpty(), 404);
        $rows = $rows->sortBy('project_title', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $letterhead = EvaluationLetterhead::forCollege(AdminCollege::id());
        if (isset($data['pdf'])) {
            $pdf = $exporter->renderTrackTitles($track, $rows, $letterhead);
            $filename = Str::slug($track).'-'.(isset($data['group']) ? 'group-'.$data['group'].'-' : '').'titles.pdf';
            return response($pdf)->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
        }

        return view('admin.reports.track-titles', compact('track', 'rows', 'letterhead'));
    }
}
