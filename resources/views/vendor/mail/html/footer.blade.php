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
