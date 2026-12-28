<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The new logo is part of the site. The logo uploaded earlier steps aside; its file stays in storage. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('settings')->where('key', 'company_logo')->delete();
    }
};
