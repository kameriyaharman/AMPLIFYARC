{{-- From and to dates for a filter bar. --}}
@props(['from' => request('from'), 'to' => request('to')])
<label><span class="sr-only">From</span><input type="date" name="from" value="{{ $from }}" class="input w-auto" title="From"></label><label><span class="sr-only">To</span><input type="date" name="to" value="{{ $to }}" class="input w-auto" title="To"></label><button class="btn btn-light">Apply</button>
