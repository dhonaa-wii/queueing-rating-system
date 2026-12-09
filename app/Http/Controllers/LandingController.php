<?php

namespace App\Http\Controllers;

use App\Models\PresentationCategory;
use App\Models\PresentationDate;
use App\Models\ResearchGroup;
use App\Services\GradePdfExporter;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Public landing page. Lists the presentations a student can still act on —
 * one presenting right now, one taking registrations (or about to), or one
 * with a presentation day still ahead — so the page opens on what is
 * happening instead of a role picker. The full list, closed ones included,
 * stays at student.categories.index.
 */
class LandingController extends Controller
{
    private const LIMIT = 6;

    public function searchTitles(Request $request)
    {
        $term = trim($request->validate(['q' => 'nullable|string|max:300'])['q'] ?? '');
        if ($term === '') {
            return response()->json([]);
        }

        $pattern = '%'.strtr($term, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $groups = $this->titleGroups();
        $projects = (clone $groups)->addSelect('g.current_project_title as title')
            ->whereRaw("LOWER(g.current_project_title) LIKE LOWER(?) ESCAPE '!'", [$pattern]);
        $proposals = $groups->join('proposed_titles as p', 'p.research_group_id', '=', 'g.id')
            ->addSelect('p.title_text as title')
            ->whereRaw("LOWER(p.title_text) LIKE LOWER(?) ESCAPE '!'", [$pattern]);

        return response()->json($projects->toBase()->union($proposals)->orderBy('title')->orderBy('college')->orderBy('category')->get());
    }

    private function titleGroups()
    {
        return PresentationCategory::query()
            ->join('research_groups as g', 'g.category_id', '=', 'presentation_categories.id')
            ->leftJoin('colleges', 'colleges.id', '=', 'presentation_categories.college_id')
            ->leftJoin('students as leader', fn ($join) => $join->on('leader.research_group_id', '=', 'g.id')->where('leader.is_leader', true))
            ->select('g.id as group_id', 'colleges.name as college', 'presentation_categories.name as category', 'leader.research_track_name as track');
    }

    public function titleDetails(Request $request, int $groupId)
    {
        $title = $request->validate(['title' => 'required|string|max:300'])['title'];
        $group = ResearchGroup::with(['category.college', 'students', 'proposedTitles'])->findOrFail($groupId);
        abort_unless($group->current_project_title === $title || $group->proposedTitles->containsStrict('title_text', $title), 404);

        return view('partials.public-title-details', compact('group'));
    }

    public function searchTracks(Request $request)
    {
        $q = $request->validate(['q' => 'nullable|string|max:300'])['q'] ?? '';
        $terms = collect(explode('/', $q))->map(fn ($s) => mb_strtolower(trim($s)))->filter(fn ($s) => $s !== '');
        $tracks = $this->titleGroups()->whereRaw("TRIM(leader.research_track_name) <> ''")
            ->where(fn ($q) => $q->whereRaw("TRIM(g.current_project_title) <> ''")
                ->orWhereExists(fn ($p) => $p->selectRaw('1')->from('proposed_titles')->whereColumn('research_group_id', 'g.id')))
            ->selectRaw('TRIM(leader.research_track_name) as track_name')->toBase()->distinct()->pluck('track_name')
            ->unique(fn ($s) => mb_strtolower($s))->filter(fn ($s) => $terms->isEmpty() || $terms->contains(fn ($term) => str_contains(mb_strtolower($s), $term)))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return response()->json($tracks->map(fn ($track) => ['track' => $track, 'url' => route('landing.track-titles', ['track' => $track])]));
    }

    public function trackTitles(Request $request, GradePdfExporter $exporter)
    {
        $data = $request->validate(['track' => 'required|string|max:150', 'pdf' => 'sometimes|in:1',
            'group' => 'required_with:title|integer', 'title' => 'required_with:group|string|max:300']);
        $track = trim($data['track']);
        $groups = $this->titleGroups()->whereRaw('LOWER(TRIM(leader.research_track_name)) = LOWER(?)', [$track])
            ->when(isset($data['group']), fn ($q) => $q->where('g.id', $data['group']));
        $projects = (clone $groups)->addSelect('g.current_project_title as project_title')->whereRaw("TRIM(g.current_project_title) <> ''");
        $proposals = $groups->join('proposed_titles as p', 'p.research_group_id', '=', 'g.id')->addSelect('p.title_text as project_title');
        $rows = $projects->toBase()->union($proposals)->orderBy('project_title')->orderBy('college')->orderBy('category')->get();
        if (isset($data['title'])) {
            $rows = $rows->whereStrict('project_title', $data['title'])->values();
        }
        abort_if($rows->isEmpty(), 404);
        $public = true;
        $letterhead = null;
        if (isset($data['pdf'])) {
            return response($exporter->renderTrackTitles($track, $rows, null, true))
                ->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'attachment; filename="'.Str::slug($track).'-titles.pdf"');
        }
        return view('admin.reports.track-titles', compact('track', 'rows', 'public', 'letterhead'));
    }

    public function __invoke()
    {
        $categories = PresentationCategory::with([
            'academicYear',
            'semester',
            'college',
            'categoryStatus',
            'presentationMode',
            'presentationDates' => fn ($query) => $query->chronological()->with('eventDateStatus'),
        ])
            ->whereHas('categoryStatus', fn ($query) => $query->whereNotIn('code', ['DRAFT', 'ARCHIVED', 'COMPLETED']))
            ->orderByDesc('created_at')
            ->get();

        // Same real-time refresh the public category list does, so the
        // registration badge follows the clock.
        $categories->each->refreshStatus();
        $categories->load('categoryStatus');

        $presentations = $categories
            ->filter(fn (PresentationCategory $category) => $category->isPubliclyVisible() && ! $category->isCompleted())
            ->map(fn (PresentationCategory $category) => $this->describe($category))
            ->filter()
            ->sortBy([['rank', 'asc'], ['sort_at', 'asc']])
            ->values();

        return view('landing', [
            'presentations' => $presentations->take(self::LIMIT),
            'presentationTotal' => $presentations->count(),
        ]);
    }

    /**
     * Null when the presentation has nothing left to act on (registration
     * closed and no day still ahead) — it stays on the full list only.
     */
    private function describe(PresentationCategory $category): ?array
    {
        $dates = $category->presentationDates;
        $running = $dates->first(fn (PresentationDate $date) => $date->isRunning());
        $nextDate = $dates->first(fn (PresentationDate $date) => $date->isOpenForScheduling());
        $registration = $category->registrationWindowStatus();

        if ($running) {
            $state = ['rank' => 0, 'label' => 'Presenting Now', 'tone' => 'success', 'live' => true,
                'detail' => 'Today · ' . $running->presentation_date->format('M j, Y'),
                'sort_at' => $running->presentation_date->timestamp];
        } elseif ($registration === 'Open') {
            $state = ['rank' => 1, 'label' => 'Registration Open', 'tone' => 'accent', 'live' => false,
                'detail' => 'Closes ' . $category->registration_closes_at->format('M j, Y · g:i A'),
                'sort_at' => $category->registration_closes_at->timestamp];
        } elseif ($registration === 'Scheduled') {
            $state = ['rank' => 2, 'label' => 'Opening Soon', 'tone' => 'info', 'live' => false,
                'detail' => 'Registration opens ' . $category->registration_opens_at->format('M j, Y · g:i A'),
                'sort_at' => $category->registration_opens_at->timestamp];
        } elseif ($nextDate) {
            $state = ['rank' => 3, 'label' => 'Upcoming', 'tone' => 'muted', 'live' => false,
                'detail' => 'Presents ' . $nextDate->presentation_date->format('M j, Y'),
                'sort_at' => $nextDate->presentation_date->timestamp];
        } else {
            return null;
        }

        return $state + [
            'category' => $category,
            'canRegister' => $registration === 'Open',
            'nextDate' => $running ?? $nextDate,
            'dayCount' => $dates->filter(fn (PresentationDate $date) => $date->isOpenForScheduling())->count(),
        ];
    }
}
