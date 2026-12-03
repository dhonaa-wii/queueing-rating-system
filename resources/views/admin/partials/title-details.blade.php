<small>{{ $group->category->name }}
    @if ($track = $group->leader()?->research_track_name)
        <span class="title-track">{{ $track }}</span>
    @endif
</small>
<h4>Researchers</h4>
@forelse ($group->students->sortByDesc('is_leader') as $student)
    <div class="title-person"><span>{{ $student->is_leader ? 'Leader' : 'Member' }}</span> {{ $student->full_name }}</div>
@empty
    <p>No researchers recorded.</p>
@endforelse
@if ($adviser)
    <h4>Adviser</h4>
    <p>{{ $adviser }}</p>
@endif
<h4>Panelists and recommendations</h4>
@if ($chosenPanel->isNotEmpty() && ($presentations->isEmpty() || $presentations->every(fn ($p) => $p['panel']->isEmpty())))
    <small>Selected at registration</small>
    @foreach ($chosenPanel as $panelist)
        @include('admin.partials.title-panelist')
    @endforeach
@endif
@forelse ($presentations as $presentation)
    <section>
        <h5>Presentation {{ $presentation['number'] }}</h5>
        @if ($presentation['date'])
            <p>Completed {{ $presentation['date'] }}</p>
        @endif
        @forelse ($presentation['panel'] as $panelist)
            @include('admin.partials.title-panelist')
            @forelse ($panelist['remarks'] as $remark)
                <p class="title-remark">{{ $remark }}</p>
            @empty
                <p class="text-body-secondary">No recommendations recorded.</p>
            @endforelse
        @empty
            <p>No seated panelists recorded.</p>
        @endforelse
    </section>
@empty
    <p>No presentation recorded for this title yet.</p>
@endforelse
