<table class="{{ $tableClass ?? 'eval-paper-researchers-table' }}">
    <thead>
        <tr>
            <th>Researchers</th>
            <th class="center">Presenter Grade</th>
            <th class="center">Innovative Pitch Grade</th>
        </tr>
    </thead>
    <tbody>
        @foreach (count($students) ? $students : [null] as $student)
            <tr>
                @if ($student)
                    <td>{{ $student['is_leader'] ? 'Presenter' : 'Member' }}: {{ $student['full_name'] }}</td>
                @else
                    <td>No researchers registered.</td>
                @endif
                <td class="eval-info-value center">
                    @if ($student && $student['is_leader'])
                        <span data-eval-presenter-score>{{ $presenterGrade !== null ? number_format($presenterGrade, 2) : '___' }}</span> / 100
                    @endif
                </td>
                @if ($loop->first)
                    <td class="eval-info-value center" rowspan="{{ $loop->count }}">
                        <span data-eval-total-score data-eval-criteria-score="{{ $pitchGrade }}">{{ $pitchGrade !== null ? number_format($pitchGrade, 2) : '___' }}</span> / 100
                    </td>
                @endif
            </tr>
        @endforeach
        @if ($adviserName !== '')
            <tr class="eval-adviser-row">
                <td>Adviser: {{ $adviserName }}</td>
                <td></td>
                <td></td>
            </tr>
        @endif
    </tbody>
</table>
