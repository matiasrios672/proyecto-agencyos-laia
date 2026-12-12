<x-mail::message :motive="$motive" :hero="$hero ?? null" :cta-url="$ctaUrl ?? null" :unsubscribe-url="$unsubscribeUrl ?? null">
{!! $bodyMarkdown !!}
</x-mail::message>
