{{-- Modal for recording any payment. The hidden key makes a repeated submission harmless. --}}
@props(['name', 'title', 'action', 'amount' => null, 'button' => 'Save payment', 'fields' => [], 'hint' => null])
@php $mine = old('_modal') === $name; @endphp
<x-modal :name="$name" :title="$title">
    <form method="POST" action="{{ $action }}" class="space-y-4">
        @csrf
        <input type="hidden" name="_modal" value="{{ $name }}"><input type="hidden" name="idem_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        @foreach ($fields as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        @if ($hint)<p class="rounded-xl bg-emerald-50 px-3.5 py-2.5 text-sm text-emerald-900">{{ $hint }}</p>@endif
        {{ $before ?? '' }}
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ([['amount', 'Amount', 'number', $amount, true], ['paid_on', 'Date', 'date', today()->toDateString(), true]] as [$field, $label, $type, $value, $must])
                <label class="block"><span class="label">{{ $label }}</span><input class="input" type="{{ $type }}" name="{{ $field }}" value="{{ $mine ? old($field) : $value }}" @if ($type === 'number') step="0.01" min="0.01" @else max="{{ today()->toDateString() }}" @endif required>
                    @if ($mine) @error($field)<span class="mt-1 block text-sm font-medium text-red-700">{{ $message }}</span>@enderror @endif</label>
            @endforeach
            <label class="block"><span class="label">Payment method</span><select class="input" name="method">@foreach (\App\Support\Options::PAYMENT_METHODS as $k => $l)<option value="{{ $k }}" @selected(($mine ? old('method') : 'upi') === $k)>{{ $l }}</option>@endforeach</select></label>
            <label class="block"><span class="label">Transaction reference</span><input class="input" name="reference" maxlength="120" value="{{ $mine ? old('reference') : '' }}">
                @if ($mine) @error('reference')<span class="mt-1 block text-sm font-medium text-red-700">{{ $message }}</span>@enderror @endif</label>
        </div>
        <label class="block"><span class="label">Remarks</span><input class="input" name="remarks" maxlength="500" value="{{ $mine ? old('remarks') : '' }}"></label>
        {{ $slot }}
        <button class="btn btn-primary w-full">{{ $button }}</button>
    </form>
</x-modal>
