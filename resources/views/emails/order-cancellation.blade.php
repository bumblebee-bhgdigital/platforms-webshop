@php
    $eur = fn (int $c) => number_format($c / 100, 2, ',', '.') . ' €';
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
        <h1 style="margin:0 0 16px;font-size:22px;">Deine Bestellung ist storniert</h1>

        <p style="margin:0 0 16px;line-height:1.5;">
            Hallo {{ $order->contact_name }},<br>
            deine Bestellung <strong>{{ $order->number }}</strong> haben wir storniert. Wir liefern sie nicht aus.
        </p>

        @if ($order->cancel_reason)
            <p style="margin:0 0 16px;line-height:1.5;white-space:pre-line;">{{ $order->cancel_reason }}</p>
        @endif

        @if ($erstattet > 0)
            <p style="margin:0 0 16px;line-height:1.5;">
                {{ $eur($erstattet) }} haben wir dir erstattet. Je nach Zahlungsart dauert es ein paar Tage, bis das Geld bei dir ankommt.
            </p>
        @endif

        @if ($offen > 0)
            <p style="margin:0 0 16px;line-height:1.5;">
                Um die Rückzahlung von {{ $eur($offen) }} kümmern wir uns und melden uns bei dir.
            </p>
        @endif

        <p style="margin:24px 0 0;line-height:1.5;">
            Fragen? Antworte einfach auf diese Mail.@if ($issuer['phone']) Oder ruf uns an: {{ $issuer['phone'] }}.@endif
        </p>
        <p style="margin:12px 0 0;">Viele Grüße<br>{{ $issuer['name'] ?? $order->shop->name }}</p>
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
