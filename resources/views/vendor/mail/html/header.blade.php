@props(['url', 'hero' => null])
@php($style = \App\Support\MailStyle::key())
@php($whiteLogo = rtrim((string) config('app.url'), '/').'/brand/logo-white.png')
{{-- Los textos de la portada llegan ya escapados desde MailTemplates. --}}
@if ($style === 'marino')
{{-- Franja marino con el logo en blanco y la referencia a la derecha; el titular dentro de la franja; filete durazno al pie. --}}
<tr>
<td class="brandbar">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="left" valign="middle"><a href="{{ $url }}" style="display: inline-block;"><img src="{{ $whiteLogo }}" class="logo" alt="{{ \App\Support\Brand::company() }}" width="84"></a></td>
@if ($hero && $hero['eyebrow'])
<td align="right" valign="middle" class="brandbar-ref">{!! $hero['eyebrow'] !!}</td>
@endif
</tr>
</table>
</td>
</tr>
@if ($hero)
<tr><td class="hero-cell"><div class="hero-title">{!! $hero['title'] !!}</div></td></tr>
@endif
<tr><td style="height:4px;line-height:4px;font-size:0;background-color:#f5a773;">&nbsp;</td></tr>
@elseif ($style === 'editorial')
{{-- Logo centrado, referencia en versalitas, titular con serif centrado y doble filete. --}}
<tr>
<td class="brandbar" align="center">
<a href="{{ $url }}" style="display: inline-block;"><img src="{{ \App\Support\Brand::logoUrl() }}" class="logo" alt="{{ \App\Support\Brand::company() }}" width="80" style="margin:0 auto;"></a>
@if ($hero && $hero['eyebrow'])
<div class="brandbar-ref">{!! $hero['eyebrow'] !!}</div>
@endif
</td>
</tr>
@if ($hero)
<tr><td class="hero-cell" align="center"><div class="hero-title">{!! $hero['title'] !!}</div></td></tr>
@endif
@else
{{-- Moderno: logo y referencia en píldora, barra celeste y titular en negrita. --}}
<tr>
<td class="brandbar">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="left" valign="middle"><a href="{{ $url }}" style="display: inline-block;"><img src="{{ \App\Support\Brand::logoUrl() }}" class="logo" alt="{{ \App\Support\Brand::company() }}" width="76"></a></td>
@if ($hero && $hero['eyebrow'])
<td align="right" valign="middle"><span class="brandbar-ref">{!! $hero['eyebrow'] !!}</span></td>
@endif
</tr>
</table>
</td>
</tr>
@if ($hero)
<tr><td class="hero-cell"><div class="hero-bar"></div><div class="hero-title">{!! $hero['title'] !!}</div></td></tr>
@endif
@endif
