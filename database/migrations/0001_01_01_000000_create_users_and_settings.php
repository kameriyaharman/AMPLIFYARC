<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('name', 80);
            $t->json('permissions');
            $t->boolean('is_system')->default(false);
            $t->timestamps();
        });

        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('role_id')->constrained();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('phone', 20)->nullable();
            $t->string('designation', 80)->nullable();
            $t->string('password');
            $t->boolean('must_change_password')->default(false);
            $t->boolean('is_active')->default(true);
            $t->boolean('is_available')->default(true);
            $t->json('permission_overrides')->nullable();
            $t->json('locality_ids')->nullable();
            $t->json('category_ids')->nullable();
            $t->string('commission_type', 20)->nullable();
            $t->decimal('commission_percent', 6, 2)->nullable();
            $t->decimal('commission_fixed', 14, 2)->nullable();
            $t->timestamp('last_lead_at')->nullable();
            $t->timestamp('last_login_at')->nullable();
            $t->string('calendar_token', 64)->unique();
            $t->rememberToken();
            $t->timestamps();
        });

        Schema::create('password_reset_tokens', function (Blueprint $t) {
            $t->string('email')->primary();
            $t->string('token');
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 80)->primary();
            $t->longText('value')->nullable();
            $t->timestamps();
        });

        Schema::create('localities', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('city', 80);
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['name', 'city']);
        });

        Schema::create('property_categories', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80)->unique();
            $t->string('segment', 20); // residential, commercial, land
            $t->boolean('has_bhk')->default(false);
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('lead_statuses', function (Blueprint $t) {
            $t->id();
            $t->string('key', 40)->unique();
            $t->string('label', 60);
            $t->string('color', 20)->default('slate');
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_closed')->default(false);
            $t->boolean('is_system')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['lead_statuses', 'property_categories', 'localities', 'settings', 'sessions', 'password_reset_tokens', 'users', 'roles'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
