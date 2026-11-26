@php
    $eur = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' €';
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',') . ' %';
    $i = $beleg['issuer'];
@endphp
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<style>
    /* dompdf setzt keinen Seitenrand von sich aus. */
    @page { margin: 18mm 15mm 16mm; }
    body { font-family: DejaVu Sans, Arial, sans-serif; color: #1f2937; font-size: 11px; line-height: 1.45; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    h1 { font-size: 18px; margin: 0; }
    .muted { color: #6b7280; }
    .num { text-align: right; white-space: nowrap; }
    .items th { text-align: left; font-size: 9px; color: #6b7280; border-bottom: 1px solid #d1d5db; padding: 6px 4px; }
    .items th.num { text-align: right; }
    .items td { padding: 5px 4px; border-bottom: 1px solid #f3f4f6; vertical-align: top; }
    .group td { background: #f3f4f6; font-weight: bold; padding: 6px 4px; }
    .sum td { padding: 4px; }
    .sum tr.total td { border-top: 2px solid #1f2937; font-weight: bold; font-size: 13px; padding-top: 8px; }
    .foot { color: #6b7280; font-size: 9px; border-top: 1px solid #e5e7eb; padding-top: 10px; margin-top: 26px; }
</style>
</head>
<body>
    <table style="margin-bottom: 18px;">
        <tr>
            <td style="vertical-align: top;">
                @if ($i['name'])
                    <strong>{{ $i['name'] }}</strong><br>
                    {{ $i['street'] }}<br>{{ $i['zip'] }} {{ $i['city'] }}
                @endif
            </td>
            <td style="vertical-align: top; text-align: right;" class="muted">
                @if ($i['tax_number'])Steuernummer {{ $i['tax_number'] }}<br>@endif
                @if ($i['vat_id'])USt-IdNr. {{ $i['vat_id'] }}<br>@endif
                @if ($i['email']){{ $i['email'] }}<br>@endif
                @if ($i['phone']){{ $i['phone'] }}@endif
            </td>
        </tr>
    </table>

    <table style="border-bottom: 2px solid #1f2937; margin-bottom: 16px;">
        <tr>
            <td style="padding-bottom: 10px;">
                <h1>{{ $beleg['titel'] }}</h1>
                <div class="muted">{{ $order->shop->name }}</div>
            </td>
            <td style="padding-bottom: 10px; text-align: right;">
                Nr. <strong>{{ $order->number }}</strong><br>
                <span class="muted">Datum {{ $beleg['datum'] }}</span>
            </td>
        </tr>
    </table>

    <table style="margin-bottom: 16px;">
        <tr>
            <td style="width: 50%; vertical-align: top;">
                <span class="muted">Kunde</span><br>
                @if ($order->company){{ $order->company }}<br>@endif
                {{ $order->contact_name }}
                @if ($order->hasBillingAddress())<br>{{ $order->billing_street }}<br>{{ $order->billing_zip }} {{ $order->billing_city }}@endif
            </td>
            <td style="width: 50%; vertical-align: top;">
                <span class="muted">Lieferung</span><br>
                {{ $beleg['leistung'] }}@if ($order->stand_number) · Stand {{ $order->stand_number }}@endif
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr><th>Artikel</th><th class="num">Menge</th><th class="num">Einzelpreis</th><th class="num">MwSt</th><th class="num">Betrag</th></tr>
        </thead>
        <tbody>
            @foreach ($beleg['lieferungen'] as $l)
                <tr class="group"><td colspan="5">{{ $l['label'] }}</td></tr>
                @foreach ($l['items'] as $it)
                    <tr>
                        <td>{{ $it['name'] }}@if ($it['size']) <span class="muted">({{ $it['size'] }})</span>@endif</td>
                        <td class="num">{{ $it['quantity'] }}</td>
                        <td class="num">{{ $eur($it['unit_cents']) }}</td>
                        <td class="num">{{ $pct($it['tax_rate']) }}</td>
                        <td class="num">{{ $eur($it['total']) }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>

    <table style="margin-top: 14px;">
        <tr>
            <td style="width: 45%;"></td>
            <td style="width: 55%;">
                <table class="sum">
                    @foreach ($beleg['steuern'] as $s)
                        <tr><td class="muted">Brutto {{ $pct($s['rate']) }}</td><td class="num">{{ $eur($s['gross_cents']) }}</td></tr>
                        <tr><td class="muted">darin MwSt {{ $pct($s['rate']) }} (netto {{ $eur($s['net_cents']) }})</td><td class="num">{{ $eur($s['vat_cents']) }}</td></tr>
                    @endforeach
                    <tr class="total"><td>Gesamt</td><td class="num">{{ $eur($beleg['total']) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="foot">
        @if ($beleg['kleinbetrag'])
            Kleinbetragsrechnung gemäß § 33 UStDV. Bezahlt
            @if ($order->payment?->method) per {{ $order->payment->method }}@endif
            am {{ $beleg['datum'] }}.
        @elseif ($beleg['rechnung_folgt'])
            Dies ist eine Bestellbestätigung, keine Rechnung. Die Rechnung erhältst du gesondert.
        @endif
        Alle Preise inkl. gesetzlicher MwSt.
        @if ($beleg['footer'])<div style="margin-top: 6px; white-space: pre-line;">{{ $beleg['footer'] }}</div>@endif
    </div>
</body>
</html>
