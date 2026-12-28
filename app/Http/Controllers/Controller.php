<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

abstract class Controller
{
    protected function me(): User
    {
        return auth()->user();
    }

    /** A record outside the employee's own work looks the same as one that does not exist. */
    protected function guard(Model $record): void
    {
        abort_unless($record::query()->visibleTo($this->me())->whereKey($record->getKey())->exists(), 404);
    }

    protected function sorted(Builder $q, Request $r, array $allowed, string $default = '-id'): Builder
    {
        $sort = (string) $r->input('sort', $default);
        $column = ltrim($sort, '-');
        if (! in_array($column, $allowed, true)) {
            [$sort, $column] = [$default, ltrim($default, '-')];
        }

        return $q->orderBy($column, str_starts_with($sort, '-') ? 'desc' : 'asc')->when($column !== 'id', fn ($q) => $q->orderByDesc('id'));
    }

    protected static function in(array $options)
    {
        return Rule::in(array_map('strval', array_keys($options)));
    }

    protected static function phoneRule(): array
    {
        return ['string', 'max:20', function ($attribute, $value, $fail) {
            $length = is_string($value) && preg_match('/^[+\d][\d\s()\-]*$/', trim($value)) ? strlen(normalise_phone($value)) : 0;
            if ($length < 10 || $length > 15) {
                $fail('Enter a valid mobile number, digits only.');
            }
        }];
    }

    protected static function paymentRules(): array
    {
        return [
            'amount' => 'required|numeric|min:0.01|max:9999999999', 'paid_on' => 'required|date|before_or_equal:today', 'method' => ['required', self::in(Options::PAYMENT_METHODS)],
            'reference' => 'nullable|string|max:120', 'remarks' => 'nullable|string|max:500', 'idem_key' => 'required|string|max:64',
        ];
    }

    protected function assignable(?int $id): ?User
    {
        return $id ? User::active()->find($id) : null;
    }
}
