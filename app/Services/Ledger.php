<?php

namespace App\Services;

use App\Models\Payment;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Guards shared by every financial entry. */
class Ledger
{
    /**
     * Runs $create at most once per form submission. A double click or a page refresh sends the same key
     * again and gets back the entry that was already made.
     *
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  class-string<T>  $class
     * @return T
     */
    public static function once(string $class, string $key, Closure $create)
    {
        try {
            return $class::where('idem_key', $key)->first() ?? DB::transaction($create);
        } catch (UniqueConstraintViolationException $e) {
            return $class::where('idem_key', $key)->first() ?? throw $e;
        }
    }

    /** The same transaction reference cannot be used twice against the same record. */
    public static function rejectRepeat(string $class, string $parent, int $parentId, ?string $reference): void
    {
        if (filled($reference) && $class::valid()->where($parent, $parentId)->where('reference', $reference)->exists()) {
            throw ValidationException::withMessages(['reference' => "A payment with reference $reference is already recorded here."]);
        }
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public static function columns(array $data): array
    {
        return [
            'amount' => round((float) $data['amount'], 2), 'paid_on' => $data['paid_on'], 'method' => $data['method'], 'reference' => $data['reference'] ?? null,
            'remarks' => $data['remarks'] ?? null, 'idem_key' => $data['idem_key'], 'created_by' => auth()->id(),
        ];
    }

    public static function markVoid(Payment $payment, string $reason): void
    {
        if ($payment->voided_at) {
            self::fail('reason', 'This payment has already been reversed.');
        }
        $payment->update(['voided_at' => now(), 'void_reason' => $reason, 'voided_by' => auth()->id()]);
    }

    public static function status(float $amount, float $paid): string
    {
        return $paid <= 0 ? ($amount <= 0 ? 'paid' : 'pending') : ($paid + 0.004 >= $amount ? 'paid' : 'partial');
    }
}
