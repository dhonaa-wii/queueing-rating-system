<small>{{ collect([$group->category->college?->name, $group->category->name])->filter()->implode(' · ') }}
    @if ($track = $group->leader()?->research_track_name)<span class="title-track">{{ $track }}</span>@endif
</small>
<h4>Researchers</h4>
@forelse ($group->students->sortByDesc('is_leader') as $student)
    <div class="title-person"><span>{{ $student->is_leader ? 'Leader' : 'Member' }}</span> {{ $student->full_name }}</div>
@empty
    <p>No researchers recorded.</p>
@endforelse
@if ($group->technical_adviser_name)
    <h4>Adviser</h4><p>{{ $group->technical_adviser_name }}</p>
@endif
