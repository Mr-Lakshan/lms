<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $doc['title'] ?? 'Report' }}</title>
<style>
    @page { margin: 16mm 14mm 18mm 14mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5pt; color: #111827; }
    .header { border-bottom: 2px solid {{ $organization?->primary_color ?? '#7E513B' }}; padding-bottom: 6pt; margin-bottom: 12pt; }
    .org { font-size: 9pt; color: #6b7280; }
    h1 { font-size: 17pt; margin: 2pt 0 2pt 0; }
    .subtitle { font-size: 9.5pt; color: #374151; }
    .kpis { width: 100%; border-collapse: separate; border-spacing: 5pt 0; margin: 0 -5pt 12pt -5pt; }
    .kpis td { border: 1px solid #e5e7eb; padding: 6pt 7pt; vertical-align: top; width: 25%; }
    .kpi-label { font-size: 7.5pt; color: #6b7280; text-transform: uppercase; letter-spacing: 0.3pt; }
    .kpi-value { font-size: 13pt; font-weight: bold; margin-top: 2pt; }
    .kpi-hint { font-size: 7.5pt; color: #6b7280; margin-top: 1pt; }
    h2 { font-size: 11.5pt; margin: 14pt 0 5pt 0; page-break-after: avoid; }
    table.data { width: 100%; border-collapse: collapse; }
    table.data th { background: #f3f4f6; color: #374151; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.3pt; text-align: left; padding: 4pt 5pt; border-bottom: 1px solid #d1d5db; }
    table.data td { padding: 3.5pt 5pt; border-bottom: 1px solid #eef0f3; vertical-align: middle; }
    table.data tr { page-break-inside: avoid; }
    th.r { text-align: right; }
    td.r { text-align: right; white-space: nowrap; }
    .nw { white-space: nowrap; }
    table.wide th { font-size: 6.5pt; padding: 3pt 4pt; letter-spacing: 0; }
    table.wide td { font-size: 8pt; padding: 3pt 4pt; }
    table.wide .bar-wrap { width: 34pt; }
    .bar-wrap { width: 60pt; height: 5pt; background: #eef0f3; display: inline-block; vertical-align: middle; margin-right: 4pt; }
    .bar { height: 5pt; background: #257de0; }
    .note { font-size: 7.5pt; color: #6b7280; margin-top: 4pt; }
    .empty { color: #6b7280; padding: 8pt 0; }
    .footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7.5pt; color: #9ca3af; }
    .footer .page:after { content: counter(page); }
</style>
</head>
<body>
    <div class="footer">
        {{ $organization?->name ?? config('app.name') }} · {{ $doc['title'] ?? 'Report' }} · generated {{ \App\Support\Regional::format(now(), 'M j, Y g:i A') }}
        <span style="float: right;">Page <span class="page"></span></span>
    </div>

    <div class="header">
        <div class="org">{{ $organization?->name ?? config('app.name') }}</div>
        <h1>{{ $doc['title'] ?? 'Report' }}</h1>
        @if(! empty($doc['subtitle']))<div class="subtitle">{{ $doc['subtitle'] }}</div>@endif
    </div>

    @if(! empty($doc['kpis']))
        <table class="kpis">
            @foreach(array_chunk($doc['kpis'], 4) as $row)
            <tr>
                @foreach($row as $kpi)
                <td>
                    <div class="kpi-label">{{ $kpi['label'] }}</div>
                    <div class="kpi-value">{{ $kpi['value'] }}</div>
                    @if(! empty($kpi['hint']))<div class="kpi-hint">{{ $kpi['hint'] }}</div>@endif
                </td>
                @endforeach
                @for($i = count($row); $i < 4; $i++)<td style="border: none;"></td>@endfor
            </tr>
            @if(! $loop->last)<tr><td colspan="4" style="border: none; padding: 2.5pt;"></td></tr>@endif
            @endforeach
        </table>
    @endif

    @foreach($doc['sections'] ?? [] as $section)
        <h2>{{ $section['title'] }}</h2>
        @if(empty($section['rows']))
            <div class="empty">No data.</div>
        @else
            @php $align = $section['align'] ?? []; $bar = $section['bar'] ?? null; $nowrap = $section['nowrap'] ?? []; @endphp
            <table class="data {{ count($section['header']) >= 9 ? 'wide' : '' }}">
                <thead>
                    <tr>
                        @foreach($section['header'] as $i => $label)
                            <th class="{{ ($align[$i] ?? 'left') === 'right' ? 'r' : '' }}">{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach($section['rows'] as $row)
                    <tr>
                        @foreach(array_values($row) as $i => $value)
                            <td class="{{ ($align[$i] ?? 'left') === 'right' ? 'r' : '' }} {{ in_array($i, $nowrap, true) || $bar === $i ? 'nw' : '' }}">
                                @if($bar === $i && is_numeric($value))
                                    <span class="bar-wrap"><div class="bar" style="width: {{ max(0, min(100, (float) $value)) }}%;"></div></span>{{ rtrim(rtrim(number_format((float) $value, 1), '0'), '.') }}%
                                @else
                                    {{ $value === null || $value === '' ? '—' : $value }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if(! empty($section['note']))<div class="note">{{ $section['note'] }}</div>@endif
    @endforeach
</body>
</html>
