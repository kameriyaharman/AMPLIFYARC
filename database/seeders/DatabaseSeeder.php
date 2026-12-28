<?php

namespace Database\Seeders;

use App\Models\LeadStatus;
use App\Models\Locality;
use App\Models\PropertyCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\DemoData;
use App\Support\Permissions;
use Illuminate\Database\Seeder;

/** Safe to run on every deployment: it only adds what is missing and never overwrites changes made in the app. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Permissions::defaults() as $slug => [$name, $permissions]) {
            Role::firstOrCreate(['slug' => $slug], ['name' => $name, 'permissions' => $permissions, 'is_system' => true]);
        }

        if (PropertyCategory::doesntExist()) {
            foreach ([['Apartment', 'residential', true], ['Independent house', 'residential', true], ['Villa', 'residential', true], ['Builder floor', 'residential', true], ['Office space', 'commercial', false], ['Shop', 'commercial', false], ['Showroom', 'commercial', false], ['Warehouse', 'commercial', false], ['Residential plot', 'land', false], ['Commercial plot', 'land', false], ['Farm land', 'land', false]] as $i => [$name, $segment, $bhk]) {
                PropertyCategory::create(['name' => $name, 'segment' => $segment, 'has_bhk' => $bhk, 'sort' => $i + 1]);
            }
        }

        $statuses = ['new' => ['New', 'sky'], 'contacted' => ['Contacted', 'teal'], 'interested' => ['Interested', 'amber'], 'site_visit_scheduled' => ['Site visit scheduled', 'violet'], 'site_visit_completed' => ['Site visit completed', 'violet'], 'negotiation' => ['Negotiation', 'amber'], 'booked' => ['Booked', 'teal'], 'converted' => ['Converted', 'emerald'], 'lost' => ['Lost', 'red'], 'not_interested' => ['Not interested', 'slate']];
        $sort = 0;
        foreach ($statuses as $key => [$label, $color]) {
            LeadStatus::firstOrCreate(['key' => $key], ['label' => $label, 'color' => $color, 'sort' => $sort += 10, 'is_system' => true, 'is_closed' => in_array($key, ['converted', 'lost', 'not_interested'], true)]);
        }

        if (Locality::doesntExist()) {
            foreach (['Arera Colony' => [23.2156, 77.4304], 'MP Nagar' => [23.2332, 77.4343], 'Kolar Road' => [23.1700, 77.4180], 'Bawadia Kalan' => [23.1860, 77.4450], 'Hoshangabad Road' => [23.1800, 77.4600], 'Ayodhya Bypass' => [23.2790, 77.4700], 'Shahpura' => [23.2010, 77.4230], 'Indrapuri' => [23.2560, 77.4640], 'Katara Hills' => [23.1700, 77.4870], 'Lalghati' => [23.2760, 77.3680], 'TT Nagar' => [23.2350, 77.4000], 'Airport Road' => [23.2830, 77.3500]] as $name => [$lat, $lng]) {
                Locality::create(['name' => $name, 'city' => 'Bhopal', 'lat' => $lat, 'lng' => $lng]);
            }
        }

        $adminRole = Role::where('slug', 'super_admin')->first();
        if (User::where('role_id', $adminRole->id)->doesntExist()) {
            $email = config('app.admin_email');
            $password = config('app.admin_password');
            if (! $email || ! $password) {
                $this->command?->warn('No super admin was created. Set ADMIN_EMAIL and ADMIN_PASSWORD, then run this again.');
            } else {
                User::create(['role_id' => $adminRole->id, 'name' => config('app.admin_name'), 'email' => $email, 'password' => $password, 'designation' => 'Super Admin']);
            }
        }

        if (config('app.seed_demo')) {
            app(DemoData::class)->seed();
        }
    }
}
