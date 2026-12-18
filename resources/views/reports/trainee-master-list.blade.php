{{-- resources/views/reports/trainee-master-list.blade.php
     PDF of Analytics > Trainee master list, with the filters applied. A4 landscape. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Trainee master list</title>
    <style>
        @page { margin: 14mm 10mm 16mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8.5pt; color: #0f172a; }
        h1 { font-size: 15pt; margin: 0 0 2mm; color: #13274f; }
        .meta { color: #475569; font-size: 9pt; margin: 0 0 1mm; }
        .warn { color: #92400e; font-size: 9pt; margin: 1mm 0 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 4mm; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { background: #e2e8f0; text-align: left; font-size: 8pt; padding: 1.8mm 1.6mm; border-bottom: 1px solid #94a3b8; }
        td { padding: 1.5mm 1.6mm; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .muted { color: #64748b; font-size: 7.5pt; }
        .right { text-align: right; }
        .nowrap { white-space: nowrap; }
        .passed { color: #15803d; font-weight: bold; }
        .failed { color: #b91c1c; font-weight: bold; }
        .not-taken { color: #92400e; font-weight: bold; }
        .badge { color: #6b21a8; font-size: 7.5pt; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8pt; color: #64748b; }
    </style>
</head>
<body>
    <div class="footer">PNP SPT Platform · Generated {{ $generatedAt }}</div>

    <h1>Trainee master list</h1>
    <p class="meta">
        {{ $total }} {{ $total === 1 ? 'result' : 'results' }} · {{ $rows->pluck('trainee_id')->unique()->count() }} trainees ·
        {{ $rows->where('result', 'Passed')->count() }} passed · {{ $rows->where('result', 'Failed')->count() }} failed ·
        {{ $rows->where('result', 'Not taken')->count() }} not taken
    </p>
    @if ($filterSummary)
        <p class="meta">Filters: {{ $filterSummary }}</p>
    @endif
    @if ($total > $max)
        <p class="warn">This PDF shows the first {{ $max }} of {{ $total }} results. Narrow the filters, or export to Excel for the full list.</p>
    @endif

    <table>
        <thead>
            <tr>
                <th style="width: 17%">Trainee</th>
                <th style="width: 17%">Unit / region</th>
                <th style="width: 15%">Course</th>
                <th style="width: 21%">Quiz or exam</th>
                <th style="width: 9%" class="right">Score</th>
                <th style="width: 8%">Result</th>
                <th style="width: 7%">Date</th>
                <th style="width: 6%">Attempts</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td><strong>{{ $r['name'] }}</strong><br><span class="muted">{{ $r['rank'] }}</span></td>
                    <td>{{ $r['unit_office'] ?: 'Not recorded' }}<br><span class="muted">{{ $r['region'] }}</span></td>
                    <td>{{ $r['course_title'] }}</td>
                    <td>
                        @if ($r['type'] === 'exam')
                            <strong>Final exam</strong>
                        @else
                            {{ $r['lesson_title'] }}<br><span class="muted">{{ $r['module_title'] }}</span>
                        @endif
                        @if ($r['badge'])
                            <br><span class="badge">{{ $r['badge'] }}</span>
                        @endif
                    </td>
                    <td class="right nowrap">
                        @if ($r['total'])
                            {{ $r['score'] }} of {{ $r['total'] }}<br><span class="muted">{{ $r['percent'] }}%</span>
                        @else
                            &ndash;
                        @endif
                    </td>
                    <td class="{{ $r['result'] === 'Passed' ? 'passed' : ($r['result'] === 'Failed' ? 'failed' : 'not-taken') }}">{{ $r['result'] }}</td>
                    <td class="nowrap">{{ $r['date'] ?? '' }}</td>
                    <td class="nowrap">{{ $r['attempts_label'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">No results match these filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
