@props(['kind', 'payment'])
@if ($payment->voided_at)
    <span class="text-xs text-red-700">Reversed: {{ $payment->void_reason }}</span>
@else
    @can('payments.void')
        <x-open modal="void-{{ $kind }}-{{ $payment->id }}" class="text-xs font-semibold text-slate-500 hover:text-red-700">Reverse</x-open>
        <x-modal name="void-{{ $kind }}-{{ $payment->id }}" title="Reverse this payment">
            <form method="POST" action="{{ route('admin.payments.void', [$kind, $payment->id]) }}" class="space-y-4">@csrf
                <p class="text-sm text-slate-600">{{ inr($payment->amount) }} dated {{ $payment->paid_on->format('d M Y') }}. The entry stays on record, marked as reversed, and balances are worked out again.</p>
                <label class="block"><span class="label">Reason</span><input class="input" name="reason" required maxlength="250"></label>
                <button class="btn btn-danger w-full">Reverse payment</button>
            </form>
        </x-modal>
    @endcan
@endif
