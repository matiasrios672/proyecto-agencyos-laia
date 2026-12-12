@props(['url', 'hero' => null])
@php($style = \App\Support\MailStyle::key())
@php($whiteLogo = rtrim((string) config('app.url'), '/').'/brand/logo-white.png')
{{-- Los textos de la portada llegan ya escapados desde MailTemplates. --}}
@if ($style === 'institucional')
{{-- Portada en degradé azul (con color sólido de respaldo): logo blanco, chip con la referencia, titular y bajada. --}}
<tr>
<td bgcolor="#162660" style="background-color:#162660;background-image:radial-gradient(circle at 92% 8%,rgba(143,176,255,0.45) 0,rgba(143,176,255,0) 40%),radial-gradient(circle at 0% 100%,rgba(79,123,255,0.5) 0,rgba(79,123,255,0) 45%),linear-gradient(135deg,#0D1740 0%,#162660 35%,#2447C9 75%,#4F7BFF 100%);">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="brandbar" align="left" style="background:transparent;">
<a href="{{ $url }}" style="display: inline-block;"><img src="{{ $whiteLogo }}" class="logo" alt="{{ \App\Support\Brand::company() }}" width="120" style="display:block;width:120px;max-width:120px;height:auto;"></a>
@if ($hero && $hero['eyebrow'])
<div style="margin-top:34px;"><span class="brandbar-ref">{!! $hero['eyebrow'] !!}</span></div>
@endif
</td>
</tr>
@if ($hero)
<tr>
<td class="hero-cell" style="background:transparent;"><div class="hero-title">{!! $hero['title'] !!}</div>@if (! empty($hero['subtitle']))<p class="hero-sub">{!! $hero['subtitle'] !!}</p>@endif</td>
</tr>
@endif
</table>
</td>
</tr>
@elseif ($style === 'marino')
{{-- Franja marino con el logo en blanco y la referencia a la derecha; el titular dentro de la franja; filete durazno al pie. --}}
<tr>
<td class="brandbar" align="center">
<a href="{{ $url }}" style="display: inline-block;"><img src="{{ $whiteLogo }}" class="logo" alt="{{ \App\Support\Brand::company() }}" width="84" style="margin:0 auto;"></a>
@if ($hero && $hero['eyebrow'])
<div style="margin-top:14px;"><div class="brandbar-ref">{!! $hero['eyebrow'] !!}</div></div>
@endif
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
<td class="brandbar" align="center">
<a href="{{ $url }}" style="display: inline-block;"><img src="{{ \App\Support\Brand::logoUrl() }}" class="logo" alt="{{ \App\Support\Brand::company() }}" width="76" style="margin:0 auto;"></a>
@if ($hero && $hero['eyebrow'])
<div style="margin-top:14px;"><span class="brandbar-ref">{!! $hero['eyebrow'] !!}</span></div>
@endif
</td>
</tr>
@if ($hero)
<tr><td class="hero-cell"><div class="hero-bar"></div><div class="hero-title">{!! $hero['title'] !!}</div></td></tr>
@endif
@endif
