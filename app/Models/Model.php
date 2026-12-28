<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;

/** Controllers and services only pass validated or computed values, so mass assignment is open here. */
abstract class Model extends Eloquent
{
    protected $guarded = [];
}
