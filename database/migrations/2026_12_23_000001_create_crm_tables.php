<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();
            $t->string('name');
            $t->string('phone', 20)->unique();
            $t->string('alt_phone', 20)->nullable()->index();
            $t->string('email')->nullable()->index();
            $t->json('types');
            $t->string('address', 500)->nullable();
            $t->string('city', 80)->nullable();
            $t->string('occupation', 120)->nullable();
            $t->date('date_of_birth')->nullable();
            $t->text('remarks')->nullable();
            $t->string('source', 30)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('properties', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();
            $t->string('title');
            $t->string('slug')->index();
            $t->text('description')->nullable();
            $t->foreignId('category_id')->constrained('property_categories');
            $t->string('listing_type', 10)->index(); // sale, rent, lease
            $t->foreignId('owner_id')->nullable()->constrained('customers');
            $t->string('address', 500)->nullable();
            $t->foreignId('locality_id')->nullable()->constrained('localities');
            $t->string('city', 80)->nullable();
            $t->string('pincode', 10)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('maps_url', 500)->nullable();
            $t->decimal('price', 14, 2)->nullable();
            $t->decimal('min_price', 14, 2)->nullable();
            $t->decimal('monthly_rent', 14, 2)->nullable();
            $t->decimal('deposit', 14, 2)->nullable();
            $t->decimal('maintenance', 14, 2)->nullable();
            $t->unsignedTinyInteger('bhk')->nullable();
            $t->unsignedTinyInteger('bathrooms')->nullable();
            $t->unsignedTinyInteger('balconies')->nullable();
            $t->decimal('area', 12, 2)->nullable();
            $t->decimal('carpet_area', 12, 2)->nullable();
            $t->string('floor', 20)->nullable();
            $t->unsignedSmallInteger('total_floors')->nullable();
            $t->string('facing', 20)->nullable();
            $t->unsignedSmallInteger('age_years')->nullable();
            $t->string('furnishing', 20)->nullable();
            $t->string('construction_status', 20)->nullable();
            $t->string('possession', 20)->nullable();
            $t->date('available_from')->nullable();
            $t->unsignedTinyInteger('parking')->default(0);
            $t->json('amenities')->nullable();
            $t->string('video_url', 500)->nullable();
            $t->text('internal_notes')->nullable();
            $t->string('status', 20)->default('draft')->index();
            $t->boolean('is_published')->default(false)->index();
            $t->boolean('is_featured')->default(false);
            $t->string('submitted_via', 20)->default('admin');
            $t->string('submitter_type', 20)->nullable();
            $t->string('submission_token', 64)->nullable()->unique();
            $t->string('review_state', 20)->nullable()->index(); // pending, changes_requested, approved, rejected
            $t->text('review_note')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->json('verification')->nullable();
            $t->unsignedInteger('views')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->date('expires_at')->nullable();
            $t->timestamp('archived_at')->nullable()->index();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('property_media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('property_id')->constrained()->cascadeOnDelete();
            $t->string('type', 20); // photo, video, floor_plan
            $t->string('path');
            $t->string('thumb')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('property_views', function (Blueprint $t) {
            $t->id();
            $t->foreignId('property_id')->constrained()->cascadeOnDelete();
            $t->date('viewed_on')->index();
            $t->unsignedInteger('count')->default(0);
            $t->unique(['property_id', 'viewed_on']);
        });

        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $t->string('requirement', 10)->index(); // buy, rent, lease, sell
            $t->foreignId('category_id')->nullable()->constrained('property_categories')->nullOnDelete();
            $t->json('locality_ids')->nullable();
            $t->unsignedTinyInteger('bhk')->nullable();
            $t->decimal('budget_min', 14, 2)->nullable();
            $t->decimal('budget_max', 14, 2)->nullable();
            $t->string('furnishing', 20)->nullable();
            $t->string('source', 30)->index();
            $t->string('status', 40)->default('new')->index();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->text('message')->nullable();
            $t->text('remarks')->nullable();
            $t->boolean('needs_home_loan')->default(false);
            $t->string('lost_reason')->nullable();
            $t->timestamp('converted_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('created_at');
        });

        Schema::create('lead_property', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $t->foreignId('property_id')->constrained()->cascadeOnDelete();
            $t->string('state', 20)->default('shortlisted'); // shortlisted, shared, liked, rejected
            $t->text('feedback')->nullable();
            $t->timestamp('shared_at')->nullable();
            $t->timestamps();
            $t->unique(['lead_id', 'property_id']);
        });

        Schema::create('activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('lead_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('property_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 30); // enquiry, call, whatsapp, email, meeting, note, status, visit, follow_up, deal, payment, system
            $t->text('body');
            $t->timestamps();
            $t->index('created_at');
        });

        Schema::create('follow_ups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('type', 20)->default('call');
            $t->dateTime('due_at')->index();
            $t->unsignedInteger('remind_minutes')->default(30);
            $t->timestamp('reminded_at')->nullable();
            $t->text('notes')->nullable();
            $t->string('status', 20)->default('pending')->index(); // pending, completed, cancelled
            $t->unsignedSmallInteger('reschedule_count')->default(0);
            $t->text('outcome')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('site_visits', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->nullable()->unique();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('property_id')->constrained();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('visit_at')->index();
            $t->string('visit_type', 10)->default('physical'); // physical, virtual
            $t->boolean('needs_pickup')->default(false);
            $t->string('pickup_address', 500)->nullable();
            $t->boolean('needs_home_loan')->default(false);
            $t->string('status', 20)->default('scheduled')->index();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->text('customer_feedback')->nullable();
            $t->text('executive_remarks')->nullable();
            $t->dateTime('next_follow_up_at')->nullable();
            $t->string('source', 30)->default('manual');
            $t->timestamp('reminded_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('saved_properties', function (Blueprint $t) {
            $t->id();
            $t->string('visitor', 64)->index();
            $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('property_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['visitor', 'property_id']);
        });

        Schema::create('saved_searches', function (Blueprint $t) {
            $t->id();
            $t->string('visitor', 64)->index();
            $t->string('name', 120);
            $t->json('filters');
            $t->timestamps();
        });

        Schema::create('otp_codes', function (Blueprint $t) {
            $t->id();
            $t->string('phone', 20)->index();
            $t->string('code_hash');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['otp_codes', 'saved_searches', 'saved_properties', 'site_visits', 'follow_ups', 'activities', 'lead_property', 'leads', 'property_views', 'property_media', 'properties', 'customers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
