<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Collection;

class MatchService
{
    /**
     * Available properties that fit a requirement, best first. Purchase or rental, category, BHK (one either
     * side) and budget (10% stretch) decide what is included. Locality, exact BHK and furnishing set the order.
     *
     * @param  array{requirement:string,category_id?:?int,locality_ids?:?array,bhk?:?int,budget_min?:?float,budget_max?:?float,furnishing?:?string}  $need
     */
    public function find(array $need, int $limit = 24, ?User $for = null): Collection
    {
        if ($need['requirement'] === 'sell') {
            return collect();
        }
        $type = $need['requirement'] === 'buy' ? ['sale'] : ($need['requirement'] === 'lease' ? ['lease', 'rent'] : ['rent']);
        $amount = $need['requirement'] === 'buy' ? 'price' : 'monthly_rent';
        $localities = array_map('intval', $need['locality_ids'] ?? []);

        return Property::inventory()->where('status', 'available')->whereIn('listing_type', $type)->with('category', 'locality', 'media')
            ->when($for, fn ($q) => $q->visibleTo($for))
            ->when($need['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($need['bhk'] ?? null, fn ($q, $bhk) => $q->whereBetween('bhk', [$bhk - 1, $bhk + 1]))
            ->when($need['budget_max'] ?? null, fn ($q, $max) => $q->where($amount, '<=', $max * 1.1))
            ->latest('id')->limit(300)->get()
            ->each(function (Property $p) use ($need, $amount, $localities) {
                $score = 40;
                $score += ! $localities || in_array($p->locality_id, $localities, true) ? 25 : 0;
                $score += empty($need['bhk']) || $p->bhk === (int) $need['bhk'] ? 15 : 0;
                $score += empty($need['budget_max']) || $need['budget_max'] >= $p->$amount ? 10 : 0;
                $score += empty($need['budget_min']) || $need['budget_min'] <= $p->$amount ? 5 : 0;
                $score += empty($need['furnishing']) || $p->furnishing === $need['furnishing'] ? 5 : 0;
                $p->match_score = $score;
            })
            ->sortByDesc('match_score')->take($limit)->values();
    }

    public function forLead(Lead $lead, int $limit = 24, ?User $for = null): Collection
    {
        return $this->find($lead->only('requirement', 'category_id', 'locality_ids', 'bhk', 'budget_min', 'budget_max', 'furnishing'), $limit, $for);
    }
}
