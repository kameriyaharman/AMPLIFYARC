<?php

namespace Tests;

use App\Models\Customer;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.seed_demo' => false, 'app.admin_email' => 'admin@example.test', 'app.admin_password' => 'Secret@12345']);
        // Record numbers repeat in the test database, so tests must never touch real uploads.
        foreach (['public_files', 'private_files', 'backups'] as $disk) {
            Storage::fake($disk);
        }
        $this->withoutVite();
        $this->seed(DatabaseSeeder::class);
    }

    protected function admin(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('slug', 'super_admin'))->firstOrFail();
    }

    protected function employee(string $role, array $data = []): User
    {
        return User::create($data + ['name' => Str::headline($role), 'email' => Str::random(8).'@example.test', 'password' => 'Secret@12345', 'role_id' => Role::where('slug', $role)->value('id'), 'is_active' => true, 'is_available' => true, 'must_change_password' => false]);
    }

    protected function property(array $data = []): Property
    {
        $owner = Customer::firstOrCreate(['phone' => '9811111111'], ['name' => 'Owner One', 'types' => ['owner']]);

        return Property::create($data + ['title' => '2 BHK flat', 'category_id' => PropertyCategory::where('name', 'Apartment')->value('id'), 'locality_id' => Locality::value('id'), 'city' => 'Bhopal', 'address' => 'House 12, Secret Street', 'listing_type' => 'sale', 'price' => 5000000, 'bhk' => 2, 'owner_id' => $owner->id, 'status' => 'available', 'is_published' => true, 'published_at' => now(), 'expires_at' => today()->addDays(60)])->refresh();
    }

    protected function money(float $amount, array $extra = []): array
    {
        return $extra + ['amount' => $amount, 'paid_on' => today()->toDateString(), 'method' => 'upi', 'idem_key' => (string) Str::uuid()];
    }

    protected function saleDeal(array $data = []): array
    {
        return $data + ['type' => 'sale', 'client_name' => 'Buyer One', 'client_phone' => '9822222222', 'owner_name' => 'Owner One', 'owner_phone' => '9811111111', 'stage' => 'negotiation', 'final_price' => 5000000, 'sale_date' => today()->toDateString(), 'client_brokerage_type' => 'percent', 'client_brokerage_value' => 1, 'owner_brokerage_type' => 'percent', 'owner_brokerage_value' => 1, 'idem_key' => (string) Str::uuid(), 'then' => 'confirm'];
    }

    protected function rentDeal(array $data = []): array
    {
        return $data + ['type' => 'rent', 'client_name' => 'Tenant One', 'client_phone' => '9833333333', 'owner_name' => 'Owner One', 'owner_phone' => '9811111111', 'stage' => 'negotiation', 'monthly_rent' => 30000, 'deposit' => 60000, 'start_date' => today()->toDateString(), 'duration_months' => 11, 'manage_rent' => 1, 'fee_type' => 'percent', 'fee_value' => 5, 'client_brokerage_type' => 'days15', 'owner_brokerage_type' => 'days15', 'idem_key' => (string) Str::uuid(), 'then' => 'confirm'];
    }
}
