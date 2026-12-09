@props(['url', 'hero' => null])
{{-- Logo a la izquierda; a la derecha, la referencia del correo (tipo y número), solo si la plantilla la trae. --}}
<tr>
<td class="brandbar">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="left" valign="middle">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ \App\Support\Brand::logoUrl() }}" class="logo" alt="{{ \App\Support\Brand::company() }}" width="76">
</a>
</td>
@if ($hero && $hero['eyebrow'])
{{-- Los textos de la portada llegan ya escapados desde MailTemplates. --}}
<td align="right" valign="middle" class="brandbar-ref">{!! $hero['eyebrow'] !!}</td>
@endif
</tr>
</table>
</td>
</tr>
@if ($hero)
<tr>
<td class="hero-cell">
<div class="hero-title">{!! $hero['title'] !!}</div>
</td>
</tr>
@endif
