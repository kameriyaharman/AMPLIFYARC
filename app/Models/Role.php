<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use Audited;

    protected $casts = ['permissions' => 'array', 'is_system' => 'boolean'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
