{{--
    Expects: $evaluationForm, $editingVersion (applicablePresentationModes loaded), $allModes, $readOnly
--}}
@php
    $selectedModeId = $editingVersion->applicablePresentationModes->first()?->id;
    $selectedModeName = $editingVersion->isTechPitch()
        ? 'Tech Pitch'
        : ($editingVersion->applicablePresentationModes->first()?->name ?? 'Not set');
@endphp

<div class="eval-tools-section">
    <h4 class="eval-tools-heading">Evaluation Sheet Type</h4>

    @if ($readOnly)
        <p class="mb-0 small">
            {{ $selectedModeName }}
        </p>
    @else
        <form method="POST" action="{{ route('admin.evaluation-library.versions.modes.sync', [$evaluationForm, $editingVersion]) }}" data-ajax="refresh">
            @csrf
            @method('PUT')
            @foreach ($allModes as $mode)
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="mode_id" value="{{ $mode->id }}"
                           id="mode-{{ $mode->id }}" data-autosave-change @checked(! $editingVersion->isTechPitch() && $selectedModeId == $mode->id) required>
                    <label class="form-check-label small" for="mode-{{ $mode->id }}">{{ $mode->name }}</label>
                </div>
            @endforeach
            <div class="form-check">
                <input class="form-check-input" type="radio" name="mode_id" value="{{ \App\Models\EvaluationFormVersion::SHEET_TECH_PITCH }}"
                       id="mode-tech-pitch" data-autosave-change @checked($editingVersion->isTechPitch()) required>
                <label class="form-check-label small" for="mode-tech-pitch">Tech Pitch</label>
            </div>
        </form>
    @endif
</div>
