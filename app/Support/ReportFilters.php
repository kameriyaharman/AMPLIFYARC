<?php

namespace App\Support;

use App\Models\Locality;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/** The filter bar shared by every report: period, employee, property, locality and transaction type. */
class ReportFilters
{
    public const PERIODS = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'quarter' => 'This quarter', 'year' => 'This financial year', 'all' => 'All time', 'custom' => 'Custom dates'];

    public function __construct(
        public string $period = 'month',
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?int $employee = null,
        public ?int $property = null,
        public ?int $locality = null,
        public ?string $type = null,
    ) {
        $now = CarbonImmutable::now();
        [$this->from, $this->to] = match ($period) {
            'today' => [$now->startOfDay(), $now->endOfDay()],
            'week' => [$now->startOfWeek(), $now->endOfWeek()],
            'month' => [$now->startOfMonth(), $now->endOfMonth()],
            'quarter' => [$now->startOfQuarter(), $now->endOfQuarter()],
            'year' => [$now->startOfYear()->month(4)->subYears($now->month < 4 ? 1 : 0), $now->startOfYear()->month(3)->addYears($now->month < 4 ? 0 : 1)->endOfMonth()],
            'custom' => [$from?->startOfDay(), $to?->endOfDay()],
            default => [null, null],
        };
    }

    public static function fromRequest(Request $r, string $default = 'month'): self
    {
        $r->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'employee' => 'nullable|integer', 'property' => 'nullable|integer', 'locality' => 'nullable|integer']);
        $period = array_key_exists((string) $r->input('period'), self::PERIODS) ? $r->input('period') : $default;
        if (! $r->filled('period') && ($r->filled('from') || $r->filled('to'))) {
            $period = 'custom';
        }

        return new self(
            $period,
            $r->filled('from') ? CarbonImmutable::parse($r->input('from')) : null,
            $r->filled('to') ? CarbonImmutable::parse($r->input('to')) : null,
            $r->integer('employee') ?: null, $r->integer('property') ?: null, $r->integer('locality') ?: null,
            array_key_exists((string) $r->input('type'), Options::DEAL_TYPES) ? $r->input('type') : null,
        );
    }

    /** True when the filter narrows the figures to part of the company. */
    public function isPartial(): bool
    {
        return $this->employee || $this->property || $this->locality || $this->type;
    }

    public function label(): string
    {
        $dates = match (true) {
            $this->from && $this->to => $this->from->format('d M Y').' to '.$this->to->format('d M Y'),
            (bool) $this->from => 'From '.$this->from->format('d M Y'),
            (bool) $this->to => 'Until '.$this->to->format('d M Y'),
            default => 'All time',
        };

        return collect([
            $dates,
            $this->employee ? User::find($this->employee)?->name : null,
            $this->property ? Property::find($this->property)?->code : null,
            $this->locality ? Locality::find($this->locality)?->name : null,
            $this->type ? Options::DEAL_TYPES[$this->type].' only' : null,
        ])->filter()->implode(' · ');
    }

    public function between($q, string $column)
    {
        return $q->when($this->from, fn ($q) => $q->where($column, '>=', $this->from->toDateTimeString()))
            ->when($this->to, fn ($q) => $q->where($column, '<=', $this->to->toDateTimeString()));
    }

    /** Applies property and locality to a model that has a property() relation. */
    private function place($q)
    {
        return $q->when($this->property, fn ($q) => $q->where('property_id', $this->property))
            ->when($this->locality, fn ($q) => $q->whereHas('property', fn ($p) => $p->where('locality_id', $this->locality)));
    }

    public function properties($q)
    {
        return $q->when($this->property, fn ($q) => $q->where('id', $this->property))->when($this->locality, fn ($q) => $q->where('locality_id', $this->locality))
            ->when($this->type, fn ($q) => $this->type === 'sale' ? $q->where('listing_type', 'sale') : $q->where('listing_type', '!=', 'sale'))
            ->when($this->employee, fn ($q) => $q->where('assigned_to', $this->employee));
    }

    public function leads($q, bool $dated = true)
    {
        $q = $this->place($q)->when($this->employee, fn ($q) => $q->where('assigned_to', $this->employee))
            ->when($this->type, fn ($q) => $q->whereIn('requirement', $this->type === 'sale' ? ['buy', 'sell'] : ['rent', 'lease']));

        return $dated ? $this->between($q, 'leads.created_at') : $q;
    }

    /** Follow-ups and site visits, by employee and by the given date column. */
    public function work($q, string $column, bool $place = false)
    {
        return $this->between(($place ? $this->place($q) : $q)->when($this->employee, fn ($q) => $q->where('assigned_to', $this->employee)), $column);
    }

    public function deals($q, bool $dated = true)
    {
        $q = $this->place($q)->when($this->employee, fn ($q) => $q->where('assigned_to', $this->employee))->when($this->type, fn ($q) => $q->where('type', $this->type));

        return $dated ? $this->between($q, 'confirmed_at') : $q;
    }

    public function viaDeal($q, bool $dated = true)
    {
        return $q->whereHas('deal', fn ($d) => $this->deals($d, $dated));
    }

    public function tenancies($q, bool $dated = true)
    {
        $q = $this->place($q)->when($this->employee, fn ($q) => $q->where('assigned_to', $this->employee))->when($this->type === 'sale', fn ($q) => $q->whereRaw('1 = 0'));

        return $dated ? $this->between($q, 'tenancies.created_at') : $q;
    }

    public function viaTenancy($q)
    {
        return $q->whereHas('tenancy', fn ($t) => $this->tenancies($t, false));
    }

    public function dues($q)
    {
        return $this->viaTenancy($q);
    }
}
