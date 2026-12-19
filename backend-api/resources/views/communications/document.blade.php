<!doctype html>
<html><head><meta charset="utf-8"><style>
@page { margin: 34px 38px 45px; }
body { font-family: DejaVu Sans, sans-serif; color: #17243a; font-size: 10px; line-height: 1.42; }
table { width: 100%; border-collapse: collapse; }
h1 { font-size: 23px; margin: 9px 0 3px; letter-spacing: -.6px; }
h2 { font-size: 12px; margin: 12px 0 6px; color: #15356b; }
.muted { color: #53657a; }
.header { border-bottom: 3px solid #17396f; padding-bottom: 13px; }
.right { text-align: right; }
.badge { padding: 5px 9px; background: #e8eef6; color: #17396f; display: inline-block; font-weight: bold; }
.card { background: #f4f7fb; padding: 10px; vertical-align: top; }
.details td { border-bottom: 1px solid #e1e6ec; padding: 3px 7px; vertical-align: top; width: 25%; }
.details .label { color: #53657a; width: 20%; }
.money td { padding: 3px 7px; border-bottom: 1px solid #e1e6ec; }
.money td:last-child { text-align: right; font-weight: bold; }
.total td { background: #17396f; color: white; font-size: 12px; }
.verify { border-top: 1px solid #e1e6ec; margin-top: 13px; padding-top: 8px; page-break-inside: avoid; }
.footer { color: #53657a; font-size: 9px; }
td { word-wrap: break-word; }
</style></head><body>
<table class="header"><tr><td>
@if(!empty($data['company']['logo_data']))<img src="{{ $data['company']['logo_data'] }}" style="max-width:150px;max-height:45px;" alt="IntelliRide">@else<strong style="font-size:22px;">IntelliRide</strong>@endif
<div class="muted">{{ $data['company']['name'] ?? 'IntelliRide' }}</div>
@if(!empty($data['company']['address']))<div>{{ $data['company']['address'] }}</div>@endif
@if(!empty($data['company']['phone']))<div>{{ $data['company']['phone'] }}</div>@endif
</td><td class="right"><strong>{{ $data['reference'] }}</strong><br><span class="muted">Issued {{ $data['issue_date'] }} · Asia/Colombo</span><br><span class="badge">{{ $data['payment_status'] }}</span></td></tr></table>
<h1>{{ $data['title'] }}</h1><p class="muted">{{ $data['message'] }}</p>
<table><tr><td class="card" style="width:50%;"><strong>Customer</strong><br>{{ $data['customer']['name'] }}<br>{{ $data['customer']['email'] }}<br>{{ $data['customer']['mobile'] }}<br>{{ $data['customer']['address'] }}</td><td class="card"><strong>{{ $data['vehicle']['name'] }}</strong><br>{{ $data['vehicle']['registration'] }} @if($data['vehicle']['year']) · {{ $data['vehicle']['year'] }} @endif<br>{{ implode(' · ',array_filter([$data['vehicle']['category'] ?? null,$data['vehicle']['fuel'] ?? null,$data['vehicle']['transmission'] ?? null,$data['vehicle']['colour'] ?? null,$data['vehicle']['seats'] ? $data['vehicle']['seats'].' seats' : null])) }}
@if($image)<br><img src="{{ $image }}" style="max-width:155px;max-height:80px;" alt="Vehicle photograph">@endif
</td></tr></table>
<h2>Booking and rental details</h2><table class="details">@foreach(array_chunk($data['details'],2,true) as $pair)<tr>@foreach($pair as $label=>$value)<td class="label">{{ $label }}</td><td>{{ $value }}</td>@endforeach @if(count($pair)===1)<td colspan="2"></td>@endif</tr>@endforeach</table>
@if(!empty($data['charge_breakdown']))<h2>Included charge details</h2><table class="money">@foreach($data['charge_breakdown'] as $label=>$value)<tr><td>{{ $label }}</td><td>{{ number_format((float)$value,2) }}</td></tr>@endforeach</table>@endif
<h2>Financial summary ({{ $data['company']['currency'] ?? 'LKR' }})</h2><table class="money">@foreach($data['financial'] as $label=>$value)<tr @if($label==='Outstanding balance') class="total" @endif><td>{{ $label }}</td><td>{{ number_format((float)$value,2) }}</td></tr>@endforeach</table>
<table class="verify"><tr><td style="width:85px"><img src="{{ $qr }}" style="width:78px;height:78px;" alt="Verification QR"></td><td><strong>Secure document verification</strong><br>Scan the QR code to check this document. Customer details require separate email access.<br><a href="{{ $url }}">Open verification</a> · {{ $data['reference'] }}<br><span class="footer">{{ $data['company']['invoice_notes'] ?? 'Thank you for choosing IntelliRide.' }} · {{ $data['status'] }}</span></td></tr></table>
</body></html>
