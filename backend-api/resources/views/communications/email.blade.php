<!doctype html>
<html lang="en"><head><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#eef2f7;color:#17243a;font-family:Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border:1px solid #dce3ed;">
<tr><td style="background:#17396f;color:#ffffff;padding:23px 28px;font-size:24px;font-weight:bold;">@if(!empty($data['company']['logo_data']))<div style="display:inline-block;background:#ffffff;padding:8px;border-radius:4px;"><img src="{{ $message->embedData(base64_decode(explode(',', $data['company']['logo_data'], 2)[1]), 'intelliride.png', 'image/png') }}" alt="IntelliRide" width="145" style="display:block;max-width:145px;"></div>@else IntelliRide @endif</td></tr>
<tr><td style="padding:26px 28px;">
@if($accessOnly)
<h1 style="font-size:24px;margin:0 0 16px;">Your secure access link</h1><p style="line-height:1.55;">Use this link to view your IntelliRide documents. It expires in one hour. If you did not request it, you can disregard this email.</p>
@else
<h1 style="font-size:24px;margin:0 0 8px;">{{ $data['title'] }}</h1><p style="color:#53657a;font-size:14px;">{{ $data['reference'] }} · {{ $data['issue_date'] }}</p>
<p style="line-height:1.55;">Hi {{ $data['customer']['name'] }},<br>{{ $data['message'] }}</p>
<table role="presentation" width="100%" style="background:#f0f4f9;border-collapse:collapse;"><tr><td style="padding:16px;">
@php($photo = $data['photo_data'] ?? null)
@if($photo)<img src="{{ $message->embedData(base64_decode(explode(',', $photo, 2)[1]), 'vehicle.jpg', 'image/jpeg') }}" alt="{{ $data['vehicle']['name'] }}" style="display:block;max-width:100%;max-height:180px;margin-bottom:10px;">@endif
<strong style="font-size:18px;">{{ $data['vehicle']['name'] }}</strong><br>{{ $data['vehicle']['registration'] }}<br><span style="font-size:13px;color:#53657a;">{{ $data['status'] }} · {{ $data['payment_status'] }}</span></td></tr></table>
<table role="presentation" width="100%" cellpadding="7" cellspacing="0" style="margin:15px 0;border-collapse:collapse;">@foreach($data['details'] as $label=>$value)<tr><td style="color:#53657a;border-bottom:1px solid #e5eaf1;">{{ $label }}</td><td style="border-bottom:1px solid #e5eaf1;">{{ $value }}</td></tr>@endforeach</table>
@if(!empty($data['charge_breakdown']))<p><strong>Included charge details</strong></p><table role="presentation" width="100%" cellpadding="7">@foreach($data['charge_breakdown'] as $label=>$value)<tr><td>{{ $label }}</td><td align="right">{{ $data['company']['currency'] ?? 'LKR' }} {{ number_format((float)$value,2) }}</td></tr>@endforeach</table>@endif
<table role="presentation" width="100%" cellpadding="7" cellspacing="0" style="margin:12px 0;border-collapse:collapse;">@foreach($data['financial'] as $label=>$value)<tr><td style="border-bottom:1px solid #e5eaf1;">{{ $label }}</td><td align="right" style="border-bottom:1px solid #e5eaf1;font-weight:bold;">{{ $data['company']['currency'] ?? 'LKR' }} {{ number_format((float)$value,2) }}</td></tr>@endforeach</table>
@endif
<table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="background:#17396f;border-radius:5px;"><a href="{{ $accessUrl }}" style="display:inline-block;padding:13px 22px;color:#ffffff;text-decoration:none;font-size:15px;font-weight:bold;">View secure details</a></td></tr></table>
<p style="font-size:13px;color:#53657a;">Private access expires in one hour. <a href="{{ $verificationUrl }}" style="color:#17396f;">Verify document or request a new link.</a></p>
@if(!$accessOnly && in_array($data['kind'],\App\Services\CustomerCommunicationData::DOCUMENTS,true))
@php($qr=(new \Endroid\QrCode\Writer\PngWriter)->write(new \Endroid\QrCode\QrCode($verificationUrl,size:200,margin:15))->getString())
<img src="{{ $message->embedData($qr,'verification.png','image/png') }}" width="100" height="100" alt="Public document verification QR">
@endif
</td></tr><tr><td style="background:#f0f4f9;padding:19px 28px;color:#53657a;font-size:12px;">{{ $data['company']['name'] ?? 'IntelliRide' }} @if(!empty($data['company']['phone'])) · {{ $data['company']['phone'] }} @endif<br>Thank you for choosing IntelliRide.</td></tr></table></td></tr></table></body></html>
