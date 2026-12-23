@props(['name'])
{!! app(\App\Support\Icons::class)->svg($name, $attributes->merge(['class' => 'size-5 shrink-0', 'aria-hidden' => 'true'])->toHtml()) !!}
