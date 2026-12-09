@props(['motive' => null, 'hero' => null, 'unsubscribeUrl' => null])
<x-mail::layout :preheader="$hero['subtitle'] ?? null">
{{-- Header --}}
<x-slot:header>
<x-mail::header :url="\App\Support\Brand::contact()['website'] ?? config('app.url')" :hero="$hero" />
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Atención por WhatsApp según el motivo del correo --}}
@php($wa = \App\Support\Brand::whatsapp($motive))
@if ($wa)
<x-slot:cta>
<x-mail::cta :wa="$wa" />
</x-slot:cta>
@endif

{{-- Cierre: firma y áreas del estudio (estas, solo en correos comerciales) --}}
<x-slot:closing>
<x-mail::signature />
</x-slot:closing>

{{-- Footer --}}
<x-slot:footer>
<x-mail::footer :unsubscribe-url="$unsubscribeUrl" />
</x-slot:footer>
</x-mail::layout>
