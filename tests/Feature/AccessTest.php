<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\Role;
use App\Models\User;
use App\Services\Reports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_reaches_only_its_modules(): void
    {
        $pages = ['approvals', 'listings', 'leads', 'customers', 'follow-ups', 'site-visits', 'deals', 'rentals', 'rent-reminders', 'rent-collection', 'owner-payouts', 'brokerage', 'commissions', 'team', 'settings'];
        $open = [
            'sales_executive' => ['listings', 'leads', 'customers', 'follow-ups', 'site-visits', 'deals'],
            'accounts_executive' => ['listings', 'customers', 'deals', 'rentals', 'rent-reminders', 'rent-collection', 'owner-payouts', 'brokerage', 'commissions'],
            'listing_manager' => ['approvals', 'listings'],
        ];
        $this->get('/admin')->assertRedirect('/login');
        foreach ($open as $role => $allowed) {
            $this->actingAs($this->employee($role))->get('/admin')->assertOk();
            foreach ($pages as $page) {
                $this->assertSame(in_array($page, $allowed, true) ? 200 : 403, $this->get("/admin/$page")->status(), "$role on $page");
            }
        }
    }

    public function test_executives_cannot_open_each_others_records(): void
    {
        [$a, $b] = [$this->employee('sales_executive'), $this->employee('sales_executive')];
        $this->actingAs($a)->post('/admin/leads', ['name' => 'Mine', 'phone' => '9811122233', 'source' => 'phone', 'requirement' => 'buy']);
        $lead = Lead::sole();
        $this->actingAs($b)->get("/admin/leads/{$lead->id}")->assertNotFound();
        $this->put("/admin/leads/{$lead->id}/status", ['status' => 'lost', 'reason' => 'x'])->assertNotFound();
        $this->get('/admin/customers')->assertDontSee('9811122233');
        $this->get("/admin/customers/{$lead->customer_id}")->assertNotFound();
        $this->get('/admin/search?q=9811122233')->assertDontSee('Mine');
        $this->get("/admin/commissions/{$a->id}")->assertForbidden();
        $this->get('/admin/leads/export?format=csv')->assertOk();
        $this->assertStringNotContainsString('9811122233', $this->get('/admin/leads/export?format=csv')->streamedContent());
    }

    public function test_permissions_can_be_changed_and_accounts_locked(): void
    {
        $sales = $this->employee('sales_executive');
        $admin = $this->admin();
        $role = Role::where('slug', 'sales_executive')->first();
        $this->actingAs($admin)->put("/admin/team/roles/{$role->id}", ['name' => $role->name, 'permissions' => ['dashboard.view', 'reports.own']])->assertSessionHasNoErrors();
        $this->actingAs($sales->fresh())->get('/admin/leads')->assertForbidden();
        $this->actingAs($admin)->post("/admin/team/{$sales->id}/active");
        $this->actingAs($sales->fresh())->get('/admin')->assertRedirect('/login');
        $this->actingAs($admin)->post("/admin/team/{$admin->id}/active")->assertStatus(422);
        $this->assertTrue(AuditLog::where('subject_type', 'Role')->exists());
    }

    public function test_admin_can_add_an_employee_who_must_choose_a_password(): void
    {
        $this->actingAs($this->admin())->post('/admin/team', ['name' => 'New Person', 'email' => 'new@example.test', 'role_id' => Role::where('slug', 'sales_executive')->value('id'), 'password' => 'Welcome123', 'commission_type' => 'custom', 'commission_percent' => 20, 'commission_fixed' => 5000])->assertSessionHasNoErrors();
        $u = User::where('email', 'new@example.test')->sole();
        auth()->logout();
        $this->post('/login', ['email' => $u->email, 'password' => 'Welcome123'])->assertRedirect();
        $this->get('/admin/leads')->assertRedirect('/admin/profile');
    }

    public function test_every_report_opens_and_exports(): void
    {
        $this->actingAs($this->admin())->post('/admin/deals', $this->saleDeal(['property_id' => $this->property()->id]));
        $this->post('/admin/deals', $this->rentDeal(['property_title' => '=HYPERLINK("x")']));
        foreach (Reports::CATALOG as $group) {
            foreach (array_keys($group['reports']) as $key) {
                $this->get("/admin/reports/$key?period=all")->assertOk();
                $this->get("/admin/reports/$key?period=month&format=print")->assertOk();
                $this->get("/admin/reports/$key?period=all&format=csv")->assertOk()->streamedContent();
            }
        }
        $this->assertStringStartsWith('%PDF', $this->get('/admin/reports/finance-summary?period=all&format=pdf')->getContent());
        $file = $this->get('/admin/reports/inventory?format=xlsx')->assertOk()->baseResponse->getFile()->getPathname();
        $this->assertSame('PK', file_get_contents($file, length: 2));
    }
}
