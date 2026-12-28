<?php

namespace App\Models;

/** Money the company spends on running the business. */
class Expense extends Payment
{
    /** Offered while typing. Any other category can be written in. */
    public const CATEGORIES = ['Office rent', 'Salaries', 'Executive commission', 'Marketing and ads', 'Travel and fuel', 'Electricity and utilities', 'Phone and internet', 'Stationery and printing', 'Repairs and maintenance', 'Legal and documentation', 'Software and website', 'Refreshments', 'Taxes and fees', 'Other'];

    public static function categories(): array
    {
        return self::valid()->distinct()->pluck('category')->merge(self::CATEGORIES)->unique()->sort()->values()->all();
    }

    public function auditLabel(): string
    {
        return "{$this->category}, ".inr($this->amount);
    }
}
