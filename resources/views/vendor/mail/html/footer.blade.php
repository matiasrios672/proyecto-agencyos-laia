@props(['unsubscribeUrl' => null])
@php
    $brand = \App\Support\Brand::class;
    $contact = $brand::contact();
    $waUrl = $brand::whatsappGeneralUrl();
    $links = array_filter([
        'Sitio web' => $contact['website'],
        'Instagram' => $contact['instagram'],
        'WhatsApp' => $waUrl,
    ]);
@endphp
<tr>
<td>
<table class="footer" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="footer-cell" align="center">
<img src="{{ rtrim((string) config('app.url'), '/') }}/brand/isotipo.png" class="footer-mark" width="34" alt="">
<p class="footer-brand">{{ $brand::company() }}</p>
@if ($links)
<p class="footer-links">
@foreach ($links as $label => $href)
<a href="{{ $href }}" class="footer-pill" target="_blank" rel="noopener">{{ $label }}</a>
@endforeach
</p>
@endif
@if ($contact['email'] || $contact['phone'])
<p class="footer-contact">
@if ($contact['email'])
<a href="mailto:{{ $contact['email'] }}">{{ $contact['email'] }}</a>
@endif
@if ($contact['email'] && $contact['phone'])
&nbsp;·&nbsp;
@endif
@if ($contact['phone'])
<a href="{{ $brand::phoneHref($contact['phone']) ?? '#' }}">{{ $contact['phone'] }}</a>
@endif
</p>
@endif
@if ($contact['address'])
<p class="footer-address">{{ $contact['address'] }}</p>
@endif
<p class="footer-legal">
@if ($unsubscribeUrl)
Le escribimos porque creemos que nuestro trabajo puede ser de utilidad para su negocio.<br><a href="{{ $unsubscribeUrl }}" style="color:#6f7894;">No deseo recibir más correos</a>.<br>
@else
Recibe este correo porque tiene una consulta, un servicio o una cuenta con {{ $brand::shortName() }}.<br>
@endif
© {{ date('Y') }} {{ $brand::company() }}</p>
</td>
</tr>
</table>
</td>
</tr>
