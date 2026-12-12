@props(['unsubscribeUrl' => null])
@php
    $brand = \App\Support\Brand::class;
    $contact = $brand::contact();
    $site = $contact['website'] ? preg_replace('#^https?://#', '', rtrim($contact['website'], '/')) : null;
    $parts = array_filter([
        $contact['email'] ? '<a href="mailto:'.e($contact['email']).'" class="footer-link">'.e($contact['email']).'</a>' : null,
        $contact['phone'] ? '<a href="'.e($brand::phoneHref($contact['phone']) ?? '#').'" class="footer-link">'.e($contact['phone']).'</a>' : null,
        $site ? '<a href="'.e($contact['website']).'" class="footer-link">'.e($site).'</a>' : null,
        $contact['instagram'] ? '<a href="'.e($contact['instagram']).'" class="footer-link">Instagram</a>' : null,
    ]);
@endphp
@if (\App\Support\MailStyle::key() === 'institucional')
{{-- Pie oscuro: logo, contacto y, si corresponde, la baja. --}}
<tr>
<td class="footer-cell" align="left" bgcolor="#0D1740" style="background-color:#0D1740;">
<img src="{{ rtrim((string) config('app.url'), '/').'/brand/logo-white.png' }}" class="footer-logo" alt="{{ $brand::company() }}" width="96" style="display:block;width:96px;height:auto;margin:0 0 14px;">
@if ($parts)
<p class="footer-contact" style="color:#B9C6E8;">{!! implode('<span class="footer-sep">&nbsp;&nbsp;·&nbsp;&nbsp;</span>', $parts) !!}</p>
@endif
@if ($contact['address'])
<p class="footer-note" style="color:#8FB0FF;">{{ $contact['address'] }}</p>
@endif
@if ($unsubscribeUrl)
<p class="footer-note" style="color:#8FB0FF;border-top:1px solid #2447C9;padding-top:14px;margin-top:14px;"><a href="{{ $unsubscribeUrl }}" class="footer-link" style="color:#FFFFFF;">No deseo recibir más correos</a></p>
@endif
</td>
</tr>
@else
<tr>
<td class="footer-cell" align="center">
@if ($parts)
<p class="footer-contact">{!! implode('<span class="footer-sep">&nbsp;&nbsp;·&nbsp;&nbsp;</span>', $parts) !!}</p>
@endif
@if ($contact['address'])
<p class="footer-note">{{ $contact['address'] }}</p>
@endif
@if ($unsubscribeUrl)
<p class="footer-note">
<a href="{{ $unsubscribeUrl }}" class="footer-link">No deseo recibir más correos</a>
</p>
@endif
</td>
</tr>
@endif
