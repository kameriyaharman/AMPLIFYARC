@props(['modal'])
<button type="button" x-data @click="$dispatch('open', '{{ $modal }}')" {{ $attributes }}>{{ $slot }}</button>
