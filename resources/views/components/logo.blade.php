@props(['light' => false])
@php $logo = setting('company_logo'); @endphp
@if ($logo)
    <img src="{{ config('filesystems.disks.public_files.driver') === 's3' ? Storage::disk('public_files')->url($logo) : route('media', $logo) }}" alt="{{ setting('company_name') }}" class="h-10 w-auto max-w-48 object-contain">
@else
    @php [$first, $rest] = array_pad(explode(' ', setting('company_name'), 2), 2, ''); @endphp
    <span class="flex items-center gap-2.5"><img src="{{ asset('favicon.svg') }}" alt="" class="size-10"><span class="leading-tight"><span class="block text-lg font-extrabold tracking-tight {{ $light ? 'text-white' : 'text-slate-900' }}">{{ $first }}</span>@if ($rest)<span class="block text-[11px] font-bold tracking-widest uppercase {{ $light ? 'text-emerald-200' : 'text-emerald-700' }}">{{ $rest }}</span>@endif</span></span>
@endif
