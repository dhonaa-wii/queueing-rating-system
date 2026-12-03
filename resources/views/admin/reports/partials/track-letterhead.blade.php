@if ($letterhead?->hasContent())
    <div style="text-align:center; border-bottom:1pt solid #cfc7bd; padding-bottom:6pt; margin-bottom:10pt">
        @foreach (['logo_path', 'secondary_logo_path'] as $slot)
            @if ($image = $letterhead->logoDataUri($slot))
                <img src="{{ $image }}" alt="" style="height:40pt; margin:0 4pt">
            @endif
        @endforeach
        @foreach (array_filter([$letterhead->line_1, $letterhead->line_2, $letterhead->line_3, $letterhead->line_4]) as $line)
            <div>{{ $line }}</div>
        @endforeach
    </div>
@endif
