@props([])
@if (\App\Support\MailStyle::key() === 'institucional')
<p class="signature-hello">Saludos cordiales,</p>
@endif
<p class="signature-name">{{ \App\Support\Brand::signature() }}</p>
