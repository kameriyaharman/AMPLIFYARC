<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;

/** All deal arithmetic. The deal form previews these same results through the calculate endpoint. */
class DealCalculator
{
    public function brokerage(string $dealType, string $type, ?float $value, float $base): float
    {
        $amount = $dealType === 'sale'
            ? match ($type) {
                'percent' => $base * (float) $value / 100,
                'fixed', 'custom' => (float) $value,
                default => 0,
            }
        : match ($type) {
            'days15' => $base / 2,
            'month1' => $base,
            'month2' => $base * 2,
            'months' => $base * (float) $value,
            'fixed' => (float) $value,
            default => 0,
        };

        return round($amount, 2);
    }

    /** The rule in force: the deal's own rule, else the executive's rule, else the company default. */
    public function commissionRule(?User $user, ?string $type = null, ?float $percent = null, ?float $fixed = null): array
    {
        if ($type) {
            return ['type' => $type, 'percent' => $percent, 'fixed' => $fixed, 'source' => 'deal'];
        }
        if ($user?->commission_type) {
            return ['type' => $user->commission_type, 'percent' => (float) $user->commission_percent, 'fixed' => (float) $user->commission_fixed, 'source' => 'executive'];
        }

        return ['type' => setting('commission_type'), 'percent' => (float) setting('commission_percent'), 'fixed' => (float) setting('commission_fixed'), 'source' => 'company'];
    }

    public function commission(array $rule, float $totalBrokerage): float
    {
        return round(match ($rule['type']) {
            'fixed' => (float) $rule['fixed'],
            'custom' => (float) $rule['fixed'] + $totalBrokerage * (float) $rule['percent'] / 100,
            default => $totalBrokerage * (float) $rule['percent'] / 100,
        }, 2);
    }

    /** An 11 month agreement from 1 January ends on 30 November. */
    public function endDate(string $start, ?int $months): ?string
    {
        return $months ? CarbonImmutable::parse($start)->addMonthsNoOverflow($months)->subDay()->toDateString() : null;
    }

    /** Fills every computed column of a deal from the values a person entered. */
    public function complete(array $d): array
    {
        $sale = $d['type'] === 'sale';
        $base = (float) ($sale ? ($d['final_price'] ?? 0) : ($d['monthly_rent'] ?? 0));
        $d['client_brokerage'] = $this->brokerage($d['type'], $d['client_brokerage_type'], isset($d['client_brokerage_value']) ? (float) $d['client_brokerage_value'] : null, $base);
        $d['owner_brokerage'] = $this->brokerage($d['type'], $d['owner_brokerage_type'], isset($d['owner_brokerage_value']) ? (float) $d['owner_brokerage_value'] : null, $base);
        if ($sale) {
            $d['deal_value'] = $base;
        } else {
            $months = ! empty($d['duration_months']) ? (int) $d['duration_months'] : null;
            $d['duration_months'] = $months;
            $d['end_date'] = ! empty($d['start_date']) ? $this->endDate($d['start_date'], $months) : null;
            $d['first_due_date'] = ($d['first_due_date'] ?? null) ?: ($d['start_date'] ?? null);
            $d['due_day'] = ($d['due_day'] ?? null) ?: ($d['first_due_date'] ? CarbonImmutable::parse($d['first_due_date'])->day : null);
            $d['deal_value'] = round($base * ($months ?? 0), 2);
        }

        return $d;
    }
}
