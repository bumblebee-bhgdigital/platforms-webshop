@php
    $eur = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' €';
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',') . ' %';
@endphp
<!DOCTYPE html>
<html lang="de">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;padding:0;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f5;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;padding:28px;">
    <tr><td>
        <p style="margin:0 0 4px;font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#6b7280;">{{ $order->shop->name }}</p>
        <h1 style="margin:0 0 16px;font-size:22px;">Danke für deine Bestellung!</h1>

        <p style="margin:0 0 16px;line-height:1.5;">
            Hallo {{ $order->contact_name }},<br>
            deine Bestellung ist bezahlt und bei uns eingegangen. Wir liefern sie
            @if ($order->stand_number) an deinen Stand <strong>{{ $order->stand_number }}</strong>@else zu den gewählten Zeiten @endif.
        </p>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;font-size:14px;">
            <tr><td style="color:#6b7280;padding:2px 0;width:140px;">Bestellnummer</td><td><strong>{{ $order->number }}</strong></td></tr>
            @if ($order->company)<tr><td style="color:#6b7280;padding:2px 0;">Firma</td><td>{{ $order->company }}</td></tr>@endif
            @if ($order->stand_number)<tr><td style="color:#6b7280;padding:2px 0;">Stand</td><td>{{ $order->stand_number }}</td></tr>@endif
        </table>

        @foreach ($beleg['lieferungen'] as $l)
            <p style="margin:18px 0 6px;font-weight:bold;font-size:14px;border-bottom:1px solid #e5e7eb;padding-bottom:6px;">Lieferung {{ $l['label'] }}</p>
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;">
                @foreach ($l['items'] as $i)
                    <tr>
                        <td style="padding:3px 0;width:44px;vertical-align:top;">{{ $i['quantity'] }}×</td>
                        <td style="padding:3px 0;vertical-align:top;">{{ $i['name'] }}@if ($i['size']) <span style="color:#6b7280;">({{ $i['size'] }})</span>@endif</td>
                        <td style="padding:3px 0;text-align:right;white-space:nowrap;vertical-align:top;">{{ $eur($i['total']) }}</td>
                    </tr>
                @endforeach
            </table>
        @endforeach

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:14px;font-size:14px;border-top:2px solid #1f2937;">
            <tr><td style="padding:8px 0 2px;font-weight:bold;">Gesamt</td><td style="padding:8px 0 2px;text-align:right;font-weight:bold;white-space:nowrap;">{{ $eur($order->total_cents) }}</td></tr>
            @foreach ($beleg['steuern'] as $s)
                <tr><td style="color:#6b7280;font-size:12px;">enthaltene MwSt {{ $pct($s['rate']) }}</td><td style="color:#6b7280;font-size:12px;text-align:right;white-space:nowrap;">{{ $eur($s['vat_cents']) }}</td></tr>
            @endforeach
        </table>

        @if ($receiptUrl)
            <p style="margin:24px 0 8px;">
                <a href="{{ $receiptUrl }}" style="display:inline-block;background:#1f2937;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:6px;font-size:14px;">{{ $beleg['titel'] }} als PDF</a>
            </p>
        @endif

        @if ($beleg['rechnung_folgt'])
            <p style="margin:16px 0 0;font-size:13px;line-height:1.5;color:#374151;">
                Für diese Bestellung bekommst du von uns zusätzlich eine Rechnung mit deiner Firmenanschrift.
            </p>
        @endif

        @if ($order->shop->notice)
            <p style="margin:16px 0 0;font-size:13px;line-height:1.5;color:#374151;white-space:pre-line;">{{ $order->shop->notice }}</p>
        @endif

        <p style="margin:24px 0 0;line-height:1.5;">
            Fragen zu deiner Bestellung? Antworte einfach auf diese Mail.@if ($beleg['issuer']['phone']) Oder ruf uns an: {{ $beleg['issuer']['phone'] }}.@endif
        </p>
        <p style="margin:12px 0 0;">Viele Grüße<br>{{ $beleg['issuer']['name'] ?? $order->shop->name }}</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
