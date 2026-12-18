{{-- resources/views/reports/training-reminders.blade.php
     PDF of trainees with unfinished courses (Supervisor > Reminders > Export PDF),
     e.g. to attach to an email blast. A4 landscape. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Trainees with unfinished courses</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9.5pt; color: #0f172a; }
        h1 { font-size: 15pt; margin: 0 0 2mm; color: #13274f; }
        .meta { color: #475569; font-size: 9pt; margin: 0 0 1mm; }
        table { width: 100%; border-collapse: collapse; margin-top: 4mm; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { background: #e2e8f0; text-align: left; font-size: 8.5pt; padding: 2mm 2mm; border-bottom: 1px solid #94a3b8; }
        td { padding: 1.8mm 2mm; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .muted { color: #64748b; font-size: 8.5pt; }
        .nowrap { white-space: nowrap; }
        .reset { color: #b91c1c; font-weight: bold; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8pt; color: #64748b; }
    </style>
</head>
<body>
    <div class="footer">PNP SPT Platform · Generated {{ $generatedAt }}</div>

    <h1>Trainees with unfinished courses</h1>
    <p class="meta">{{ $rows->count() }} {{ $rows->count() === 1 ? 'record' : 'records' }} · {{ $rows->pluck('trainee_id')->unique()->count() }} trainees</p>
    @if ($filterSummary)
        <p class="meta">Filters: {{ $filterSummary }}</p>
    @endif

    <table>
        <thead>
            <tr>
                <th style="width: 19%">Trainee</th>
                <th style="width: 20%">Unit / region</th>
                <th style="width: 17%">Email</th>
                <th style="width: 17%">Course</th>
                <th style="width: 19%">Modules not done</th>
                <th style="width: 8%">Last reminder</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td>
                        <strong>{{ $r['name'] }}</strong><br>
                        <span class="muted">{{ $r['rank'] }}</span>
                    </td>
                    <td>
                        {{ $r['unit_office'] ?: 'Not recorded' }}<br>
                        <span class="muted">{{ $r['region'] }}</span>
                    </td>
                    <td>{{ $r['email'] }}</td>
                    <td>
                        {{ $r['course_title'] }}
                        @if ($r['status'] === 'Course reset')
                            <br><span class="reset">Course reset</span>
                        @endif
                    </td>
                    <td>
                        @if (count($r['modules_not_done']))
                            {{ collect($r['modules_not_done'])->pluck('title')->join('; ') }}
                            <br><span class="muted">{{ $r['modules_done'] }} of {{ $r['modules_total'] }} done</span>
                        @elseif ($r['modules_total'] > 0)
                            All modules done; final exam not passed
                        @else
                            <span class="muted">No modules</span>
                        @endif
                    </td>
                    <td class="nowrap">{{ $r['last_reminded_at'] ?? 'Never' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No trainees match these filters.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
