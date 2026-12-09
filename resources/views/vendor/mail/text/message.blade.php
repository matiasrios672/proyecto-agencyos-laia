@props(['motive' => null, 'hero' => null, 'unsubscribeUrl' => null])
<x-mail::layout>
{{-- Body --}}
@if ($hero)
{!! html_entity_decode(strip_tags($hero['title']), ENT_QUOTES) !!}
{!! html_entity_decode(strip_tags($hero['subtitle']), ENT_QUOTES) !!}

@endif
{{ $slot }}

{{-- Footer --}}
<x-slot:footer>
© {{ date('Y') }} {{ \App\Support\Brand::company() }}
@if ($unsubscribeUrl)
Si no desea recibir más correos: {{ $unsubscribeUrl }}
@endif
</x-slot:footer>
</x-mail::layout>
