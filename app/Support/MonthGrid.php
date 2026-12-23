<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** The six-week grid behind the month calendars. */
class MonthGrid
{
    public CarbonImmutable $month;

    public CarbonImmutable $start;

    public CarbonImmutable $end;

    public function __construct(?string $month)
    {
        $this->month = CarbonImmutable::parse(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $month) ? "$month-01" : today()->startOfMonth());
        $this->start = $this->month->startOfWeek();
        $this->end = $this->month->endOfMonth()->endOfWeek();
    }

    /** @return CarbonImmutable[] */
    public function days(): array
    {
        $days = [];
        for ($d = $this->start; $d->lte($this->end); $d = $d->addDay()) {
            $days[] = $d;
        }

        return $days;
    }
}
