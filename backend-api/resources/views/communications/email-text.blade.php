IntelliRide
@if($accessOnly)
Your secure access link expires in one hour.
@else
{{ $data['title'] }} — {{ $data['reference'] }}
Hello {{ $data['customer']['name'] }},
{{ $data['message'] }}
@foreach($data['details'] as $label=>$value)
{{ $label }}: {{ $value }}
@endforeach
@foreach($data['financial'] as $label=>$value)
{{ $label }}: {{ $data['company']['currency'] ?? 'LKR' }} {{ number_format((float)$value,2) }}
@endforeach
@endif
Secure access: {{ $accessUrl }}
Public verification: {{ $verificationUrl }}
