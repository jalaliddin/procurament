@php
    use App\Services\Reports\ReportService;
    $numeric = ['money', 'qty', 'int', 'year', 'percent'];
@endphp
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="utf-8">
<title>{{ $header['title'] }}</title>
<style>
    @page { margin: 12mm 10mm 14mm 10mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 7.5pt; color: #111; }
    .company { font-size: 8pt; color: #555; }
    h1 { font-size: 12pt; margin: 2px 0 4px; }
    .meta { color: #444; margin-bottom: 6px; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 0.6px solid #888; padding: 2px 3px; vertical-align: top; }
    th { background: #1f4e79; color: #fff; font-weight: bold; text-align: left; }
    tr:nth-child(even) td { background: #f4f6f9; }
    .r { text-align: right; white-space: nowrap; }
    .total td { font-weight: bold; background: #e3e8ef; }
    .note { margin-top: 6px; color: #8a4b00; }
    .footer { position: fixed; bottom: -8mm; left: 0; right: 0; font-size: 7pt; color: #777; }
</style>
</head>
<body>
<div class="footer">{{ config('app.name') }} — {{ $header['generated'] }}</div>
<div class="company">{{ app(\App\Services\SettingsService::class)->get('company.name', config('app.name')) }}</div>
<h1>{{ $header['title'] }}</h1>
<div class="meta">{{ $header['filters'] }}<br>{{ $header['generated'] }} · {{ __('Qatorlar: :n', ['n' => $count]) }}</div>

<table>
    <thead>
    <tr>
        @foreach ($columns as $col)
            <th @class(['r' => in_array($col['type'], $numeric, true)])>{{ $col['label'] }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @forelse ($rows as $row)
        <tr>
            @foreach ($columns as $key => $col)
                <td @class(['r' => in_array($col['type'], $numeric, true)])>{{ ReportService::displayValue($row[$key] ?? null, $col['type']) }}</td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($columns) }}">{{ __('Ma’lumot topilmadi') }}</td></tr>
    @endforelse
    @if ($totals !== null && count($rows) > 0)
        <tr class="total">
            @foreach ($columns as $key => $col)
                <td @class(['r' => in_array($col['type'], $numeric, true)])>{{ $loop->first ? __('Jami') : ReportService::displayValue($totals[$key] ?? null, $col['type']) }}</td>
            @endforeach
        </tr>
    @endif
    </tbody>
</table>
@if ($truncated)
    <div class="note">{{ __('PDF’da dastlabki :limit qator ko‘rsatildi (jami :count). To‘liq ma’lumot uchun Excel eksportidan foydalaning.', ['limit' => $limit, 'count' => $count]) }}</div>
@endif
</body>
</html>
