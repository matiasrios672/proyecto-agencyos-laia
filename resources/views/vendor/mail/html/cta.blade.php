@props(['wa'])
@if (\App\Support\MailStyle::key() === 'institucional')
{{-- «Próximo paso»: bloque azul con el botón blanco en píldora. --}}
<table class="cta" width="100%" cellpadding="0" cellspacing="0" role="presentation" bgcolor="#162660" style="background-color:#162660;background-image:radial-gradient(circle at 0% 0%,rgba(143,176,255,0.4) 0,rgba(143,176,255,0) 40%),linear-gradient(135deg,#162660 0%,#2447C9 60%,#4F7BFF 100%);">
<tr>
<td class="cta-cell" align="center">
<p class="cta-eyebrow" style="color:#DCE8F8;">Próximo paso</p>
<p class="cta-title" style="color:#FFFFFF;">{{ $wa['title'] }}</p>
<p class="cta-text" style="color:#DCE8F8;">{{ $wa['text'] }}</p>
<a href="{{ $wa['url'] }}" class="cta-link" target="_blank" rel="noopener" style="background-color:#FFFFFF;color:#162660;">{{ $wa['label'] ?? 'Escribirnos por WhatsApp' }} &rarr;</a>
</td>
</tr>
</table>
@else
<table class="cta" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="cta-cell" align="left">
<p class="cta-title">{{ $wa['title'] }}</p>
<p class="cta-text">{{ $wa['text'] }}</p>
<a href="{{ $wa['url'] }}" class="cta-link" target="_blank" rel="noopener">{{ $wa['label'] ?? 'Escribirnos por WhatsApp' }} &rarr;</a>
</td>
</tr>
</table>
@endif
