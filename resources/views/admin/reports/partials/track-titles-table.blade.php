@php($public = $public ?? false)
<table class="track-table">
    @if ($public)
        <thead><tr><th scope="col">#</th><th scope="col">College</th><th scope="col">Research title</th>@unless ($pdf)<th scope="col">Actions</th>@endunless</tr></thead>
    @else
    <thead><tr><th scope="col">#</th><th scope="col">Registered</th><th scope="col">Title and researchers</th><th scope="col">Recommendations</th></tr></thead>
    @endif
    <tbody>
    @foreach ($rows as $row)
        <tr id="title-{{ $loop->iteration }}" tabindex="-1">
            <td>{{ $loop->iteration }}</td>
            @if ($public)
            <td>{{ $row->college }}</td>
            <td><div class="category">{{ $row->category }}</div><strong class="project-title">{{ $row->project_title }}</strong></td>
            @else
            <td>{{ $row->registered_at?->format('M j, Y') ?? '—' }}</td>
            <td>
                <div class="category">{{ $row->category_name }}</div>
                <strong class="project-title">{{ $row->project_title }}</strong>
                @foreach ($row->students as $student)
                    <div>{{ $student->is_leader ? 'Leader' : 'Member' }} · {{ $student->full_name }}</div>
                @endforeach
                @if ($row->adviser_name)<div>Adviser · {{ $row->adviser_name }}</div>@endif
            </td>
            @endif
            @if (! $public || ! $pdf)
            <td>
                @unless ($pdf)
                    <div class="row-actions no-print">
                        <button type="button" data-print class="btn btn-sm btn-outline-brand">Print</button>
                        <a class="btn btn-sm btn-outline-brand" href="{{ route($public ? 'landing.track-titles' : 'admin.dashboard.track-titles', ['track' => $track, 'group' => $row->group_id, 'title' => $row->project_title, 'pdf' => 1]) }}">Export PDF</a>
                    </div>
                @endunless
                @unless ($public)
                @forelse ($row->attempts as $attempt)
                    <div class="category">Presentation {{ $attempt->attempt_number }} · {{ $attempt->completed_at?->format('M j, Y') }}</div>
                    @forelse ($attempt->comments as $comment)
                        <div class="reference">{{ $comment->panelist }}</div>
                        <div class="remark">{{ $comment->comment }}</div>
                    @empty
                        <div>No recommendations recorded.</div>
                    @endforelse
                @empty
                    <span class="category">No completed presentation.</span>
                @endforelse
                @endunless
            </td>
            @endif
        </tr>
    @endforeach
    </tbody>
</table>
