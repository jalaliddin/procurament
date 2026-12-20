@php
    $fmtQty = fn ($v) => rtrim(rtrim(number_format((float) $v, 3, ',', ' '), '0'), ',');
    $fmtMoney = fn ($v) => number_format((float) $v, 2, ',', ' ');
    $purchaseItems = $items->filter(fn ($i) => (float) $i->purchase_quantity > 0);
@endphp
<!DOCTYPE html>
<html lang="uz">
<head>
<meta charset="utf-8">
<title>Topshiriq xati {{ $assignment->number }}</title>
<style>
    @page { margin: 22mm 18mm 20mm 22mm; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5pt; color: #111; line-height: 1.45; }
    .header { border-bottom: 1.5px solid #222; padding-bottom: 6px; margin-bottom: 14px; }
    .company { font-size: 13pt; font-weight: bold; }
    .muted { color: #555; font-size: 9pt; }
    .meta td { padding: 1px 0; vertical-align: top; }
    h1 { font-size: 13pt; text-align: center; margin: 16px 0 4px; text-transform: uppercase; letter-spacing: .5px; }
    .subtitle { text-align: center; margin-bottom: 14px; }
    table.items { width: 100%; border-collapse: collapse; margin: 8px 0 12px; font-size: 9.5pt; }
    table.items th, table.items td { border: 0.7px solid #444; padding: 4px 5px; }
    table.items th { background: #eee; font-weight: bold; }
    .r { text-align: right; white-space: nowrap; }
    .total td { font-weight: bold; }
    .approvals td { padding: 2px 0; vertical-align: top; }
    .note { margin-top: 18px; padding: 6px 8px; border: 0.7px dashed #888; font-size: 8.5pt; color: #444; }
    .sign { margin-top: 26px; width: 100%; }
    .sign td { padding-top: 18px; vertical-align: bottom; }
    .line { border-bottom: 0.7px solid #222; width: 150px; display: inline-block; }
</style>
</head>
<body>
<div class="header">
    <div class="company">{{ $company['name'] }}</div>
    <div class="muted">
        {{ collect([$company['address'], $company['tin'] ? 'STIR: '.$company['tin'] : null, $company['phone'], $company['email']])->filter()->implode(' · ') }}
    </div>
</div>

<table class="meta" width="100%">
    <tr>
        <td width="55%">Xat raqami: <b>{{ $assignment->letter_number }}</b><br>Sana: <b>{{ $assignment->letter_date?->format('d.m.Y') }}</b></td>
        <td width="45%">
            Kimga: <b>{{ $assignment->sscOrganization?->name }}</b><br>
            <span class="muted">Xarid jarayonini tashkil etish uchun</span>
        </td>
    </tr>
</table>

<h1>Xarid topshirig‘i</h1>
<div class="subtitle">Xarid so‘rovi <b>{{ $request->number }}</b> asosida</div>

<p>
    {{ $request->organization?->name }} «{{ $request->department?->name }}» bo‘limining {{ $request->request_date?->format('d.m.Y') }} sanadagi
    <b>«{{ $request->title }}»</b> nomli xarid so‘rovi belgilangan tartibda kelishildi va tasdiqlandi.
    Quyidagi tovar (ish, xizmat)lar xaridini tashkil etish
    <b>{{ $assignment->due_date?->format('d.m.Y') }}</b> sanagacha topshiriladi.
</p>

<p><b>Asoslash:</b> {{ $request->justification }}</p>
@if($request->annualPlan)
<p class="muted">Yillik talabnoma: {{ $request->annualPlan->title }} ({{ $request->annualPlan->year }}-yil, {{ $request->annualPlan->version }}-versiya)</p>
@endif

<table class="items">
    <thead>
    <tr>
        <th width="4%">№</th>
        <th>Nomi va texnik xususiyatlari</th>
        <th width="9%">O‘lchov</th>
        <th width="11%" class="r">Miqdor</th>
        <th width="15%" class="r">Narx ({{ $assignment->currency }})</th>
        <th width="17%" class="r">Summa ({{ $assignment->currency }})</th>
    </tr>
    </thead>
    <tbody>
    @foreach($purchaseItems->values() as $i => $item)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td><b>{{ $item->name }}</b>@if($item->specifications)<br><span class="muted">{{ $item->specifications }}</span>@endif</td>
            <td>{{ $item->unit?->short_name ?? $item->unit?->name }}</td>
            <td class="r">{{ $fmtQty($item->purchase_quantity) }}</td>
            <td class="r">{{ $fmtMoney($item->unit_price) }}</td>
            <td class="r">{{ $fmtMoney($item->purchase_amount) }}</td>
        </tr>
    @endforeach
    <tr class="total">
        <td colspan="5" class="r">Jami:</td>
        <td class="r">{{ $fmtMoney($assignment->total_amount) }}</td>
    </tr>
    </tbody>
</table>

@php $fromStock = $items->filter(fn ($i) => (float) $i->reserved_quantity > 0); @endphp
@if($fromStock->isNotEmpty())
<p class="muted">Ombordan qoplangan qism (xarid qilinmaydi):
    {{ $fromStock->map(fn ($i) => $i->name.' — '.$fmtQty($i->reserved_quantity).' '.($i->unit?->short_name ?? ''))->implode('; ') }}
</p>
@endif

<p><b>Kelishuv tarixi:</b></p>
<table class="approvals" width="100%">
    <tr><td width="30%">So‘rov muallifi</td><td>{{ $request->requester?->name }} — {{ $request->submitted_at?->timezone($tz)->format('d.m.Y H:i') }}</td></tr>
    @foreach($stages as $code => $label)
        @if($approvals->has($code))
            <tr><td>{{ $label }}</td><td>{{ $approvals[$code]->user?->name }} — tasdiqlangan {{ $approvals[$code]->created_at?->timezone($tz)->format('d.m.Y H:i') }}</td></tr>
        @endif
    @endforeach
</table>

<table class="sign">
    <tr>
        <td width="45%">{{ $director['position'] ?: 'Rahbar' }}</td>
        <td width="30%"><span class="line">&nbsp;</span></td>
        <td width="25%">{{ $director['name'] }}</td>
    </tr>
</table>

<div class="note">
    Ushbu hujjat procurament tizimida avtomatik shakllantirildi. Elektron tasdiqlashlar yuqoridagi kelishuv tarixida qayd etilgan.
    Hujjatda imzo tasviri mavjud emas; rasmiy imzo belgilangan tartibda qo‘yiladi.
</div>
</body>
</html>
