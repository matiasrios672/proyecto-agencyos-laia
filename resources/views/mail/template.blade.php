<x-mail::message :motive="$motive" :hero="$hero ?? null" :unsubscribe-url="$unsubscribeUrl ?? null">
{!! $bodyMarkdown !!}
</x-mail::message>
