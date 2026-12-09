@props(['url', 'hero' => null])
<tr>
<td class="hero-cell">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ \App\Support\Brand::logoUrl() }}" class="logo" alt="{{ \App\Support\Brand::company() }}" width="112">
</a>
@if ($hero)
{{-- Los textos de la portada llegan ya escapados desde MailTemplates. --}}
@if ($hero['eyebrow'])
<div class="hero-eyebrow">{!! $hero['eyebrow'] !!}</div>
@endif
<div class="hero-title">{!! $hero['title'] !!}</div>
@if ($hero['subtitle'])
<div class="hero-subtitle">{!! $hero['subtitle'] !!}</div>
@endif
@endif
</td>
</tr>
<tr>
<td class="header-stripe" height="6">&nbsp;</td>
</tr>
