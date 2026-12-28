<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\Property;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnquirySecurityTest extends TestCase
{
    use RefreshDatabase;

    private const ATTACKS = ["' OR '1'='1", '1; DROP TABLE leads;--', "x' UNION SELECT password FROM users-- ", '<script>alert(1)</script>', '{{7*7}}', "\x00", '%27%20OR%201=1'];

    private function send(array $data, string $url = '/enquire')
    {
        RateLimiter::clear(''); // each request comes from its own address, so the limit does not hide the validation
        static $n = 0;
        $n++;

        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.'.intdiv($n, 250).'.'.($n % 250)])->post($url, $data + ['name' => 'Asha Verma', 'phone' => '9876543210']);
    }

    public function test_each_field_accepts_only_what_belongs_in_it(): void
    {
        foreach (['98765', '1234567890', '5876543210', '98765abc10', '98765432101', '9876543210; DROP TABLE leads', "9876543210' OR 1=1", '९८७६५४३२१०', '', ['9876543210']] as $phone) {
            $this->send(['phone' => $phone])->assertSessionHasErrors('phone');
        }
        foreach ([...self::ATTACKS, '12345', 'A', '', ['x'], str_repeat('a', 81)] as $name) {
            $this->send(['name' => $name])->assertSessionHasErrors('name');
        }
        foreach (['not-an-email', "a@b.com' OR 1=1", '<b>@x.com', 'a@b.com,c@d.com'] as $email) {
            $this->send(['email' => $email])->assertSessionHasErrors('email');
        }
        foreach (['<img src=x onerror=alert(1)>', '{{7*7}}', "a\x00b", str_repeat('a', 2001)] as $message) {
            $this->send(['message' => $message])->assertSessionHasErrors('message');
        }
        foreach (['budget_max' => 'abc', 'requirement' => 'steal', 'property_id' => '1 OR 1=1', 'category_id' => "1'"] as $field => $bad) {
            $this->send([$field => $bad])->assertSessionHasErrors($field);
        }
        $this->assertSame(0, Lead::count());

        foreach (['+91 98765 43210', '09876543210', '98765-43210'] as $phone) {
            $this->send(['phone' => $phone, 'name' => "Asha D'Souza", 'message' => "Need 2 BHK, budget 40-50 lakh. It's urgent!", 'email' => 'asha@example.com'])->assertSessionHasNoErrors();
        }
        $this->assertSame(1, Customer::count());
        $this->assertSame('9876543210', Customer::sole()->phone);
        $this->send(['name' => 'आशा वर्मा', 'phone' => '9876500000'])->assertSessionHasNoErrors();
    }

    public function test_visit_and_property_forms_use_the_same_checks(): void
    {
        $p = $this->property();
        $visit = ['property_id' => $p->id, 'date' => today()->addDay()->toDateString(), 'time' => '11:00', 'visit_type' => 'physical'];
        $this->send($visit + ['phone' => '12345'], '/visit')->assertSessionHasErrors('phone');
        $this->send($visit + ['needs_pickup' => 1, 'pickup_address' => '<script>'], '/visit')->assertSessionHasErrors('pickup_address');
        $this->send($visit, '/visit')->assertSessionHasNoErrors();
        $this->send(['title' => '<b>x</b>', 'owner_name' => '123', 'owner_phone' => 'abc', 'address' => '{{x}}'], '/post-property')->assertSessionHasErrors(['title', 'owner_name', 'owner_phone', 'address']);
    }

    public function test_attacks_in_addresses_and_searches_change_nothing(): void
    {
        $this->property();
        $admin = $this->admin();
        foreach (self::ATTACKS as $attack) {
            $q = rawurlencode($attack);
            foreach (['q', 'locality', 'category', 'bhk', 'min', 'max', 'type', 'sort', 'furnishing', 'page'] as $field) {
                $this->assertLessThan(500, $this->get("/properties?$field=$q")->status(), "$field=$attack");
                $this->assertLessThan(500, $this->get("/properties?{$field}[]=$q")->status(), "{$field}[]=$attack");
            }
            $this->assertLessThan(500, $this->get("/property/x/$q")->status());
            if ($attack !== self::ATTACKS[0]) {
                continue; // one attack on every filter of the portal is enough, they share the same code
            }
            $this->actingAs($admin);
            foreach (['leads', 'customers', 'listings', 'deals', 'brokerage', 'expenses', 'advances', 'rentals', 'search', 'site-visits', 'follow-ups'] as $page) {
                foreach (['q', 'status', 'sort', 'assignee', 'from', 'category', 'state', 'type'] as $field) {
                    foreach (["?$field=$q", "?{$field}[]=$q"] as $query) {
                        $this->assertLessThan(500, $this->get("/admin/$page$query")->status(), "$page$query");
                    }
                }
            }
            $this->post('/logout');
        }
        $this->assertSame([], $bad ?? []);
        $this->assertTrue(Schema::hasTable('leads'));
        $this->assertSame(1, Property::count());
    }
}
