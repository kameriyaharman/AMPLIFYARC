<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Locality;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** An agent from the account an administrator creates to the limits of what the agent can open. */
class AgentTest extends TestCase
{
    use RefreshDatabase;

    private function lead(User $to, string $phone, array $data = []): Lead
    {
        $this->actingAs($this->admin())->post('/admin/leads', $data + ['name' => "Customer $phone", 'phone' => $phone, 'source' => 'phone', 'requirement' => 'buy', 'assigned_to' => $to->id])->assertSessionHasNoErrors();

        return Lead::latest('id')->first();
    }

    public function test_agent_account_from_creation_to_deactivation(): void
    {
        $admin = $this->admin();
        $role = Role::where('slug', 'agent')->value('id');
        $this->actingAs($admin)->get('/admin/team/create?role=agent')->assertOk();
        $this->post('/admin/team', ['name' => 'Ravi Agent', 'email' => 'ravi@example.test', 'phone' => '9876543210', 'role_id' => $role, 'password' => 'First@123', 'is_available' => 1])->assertSessionHasNoErrors();
        $this->post('/logout');

        $agent = User::where('email', 'ravi@example.test')->sole();
        $this->post('/login', ['email' => 'ravi@example.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'ravi@example.test', 'password' => 'First@123'])->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/admin/profile');
        $this->put('/admin/profile/password', ['current_password' => 'First@123', 'password' => 'Second@456', 'password_confirmation' => 'Second@456'])->assertSessionHasNoErrors();
        $this->get('/admin')->assertOk()->assertSee('Welcome, Ravi Agent')->assertSee('My leads')->assertDontSee('Net profit')->assertDontSee('Team Management')->assertDontSee('Expenses');
        $this->post('/logout');

        $this->actingAs($admin)->post("/admin/team/{$agent->id}/password", ['password' => 'Third@789'])->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post('/login', ['email' => 'ravi@example.test', 'password' => 'Second@456'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => 'ravi@example.test', 'password' => 'Third@789'])->assertRedirect('/admin');
        $this->post('/logout');
        $this->actingAs($admin)->post("/admin/team/{$agent->id}/active");
        $this->post('/logout');
        $this->post('/login', ['email' => 'ravi@example.test', 'password' => 'Third@789'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_sign_in_opens_the_first_page_the_role_allows(): void
    {
        $agent = $this->employee('agent');
        Role::where('slug', 'agent')->update(['permissions' => json_encode(['leads.view', 'listings.view'])]);
        $sign = fn () => $this->post('/login', ['email' => $agent->email, 'password' => 'Secret@12345']);
        $sign()->assertRedirect('/admin/leads');
        $this->get('/admin')->assertRedirect('/admin/leads');
        $this->get('/login')->assertRedirect('/admin');
        $this->post('/logout');
        // A page they asked for before signing in opens only when it is theirs.
        $this->get('/admin/settings')->assertRedirect('/login');
        $sign()->assertRedirect('/admin/leads');
        $this->post('/logout');
        $this->get('/admin/listings?status=available')->assertRedirect('/login');
        $sign()->assertRedirect('/admin/listings?status=available');
        $this->post('/logout');
        Role::where('slug', 'agent')->update(['permissions' => '[]']);
        $sign()->assertRedirect('/admin/profile');
    }

    public function test_agent_reaches_only_assigned_leads_and_related_properties(): void
    {
        [$agent, $other] = [$this->employee('agent'), $this->employee('agent')];
        [$here, $there, $far] = Locality::limit(3)->pluck('id');
        $given = $this->property(['title' => 'Given flat', 'assigned_to' => $agent->id, 'locality_id' => $far, 'min_price' => 4321000]);
        $asked = $this->property(['title' => 'Asked flat', 'locality_id' => $far]);
        $area = $this->property(['title' => 'Area flat', 'locality_id' => $here]);
        $draft = $this->property(['title' => 'Hidden draft', 'locality_id' => $here, 'is_published' => false]);
        $hidden = $this->property(['title' => 'Unrelated flat', 'locality_id' => $far]);
        $mine = $this->lead($agent, '9811122233', ['property_id' => $asked->id, 'locality_ids' => [$here]]);
        $theirs = $this->lead($other, '9811122244', ['property_id' => $hidden->id]);

        $this->actingAs($agent);
        $this->get('/admin/leads')->assertSee('9811122233')->assertDontSee('9811122244');
        $this->get("/admin/leads/{$mine->id}")->assertOk()->assertSee('Area flat')->assertDontSee('Unrelated flat');
        $this->get("/admin/leads/{$theirs->id}")->assertNotFound();
        $this->put("/admin/leads/{$theirs->id}/status", ['status' => 'contacted'])->assertNotFound();
        $this->put("/admin/leads/{$mine->id}/status", ['status' => 'contacted'])->assertSessionHasNoErrors();
        $this->post('/admin/leads/assign', ['leads' => [$theirs->id], 'assigned_to' => $agent->id])->assertForbidden();
        $this->get("/admin/customers/{$theirs->customer_id}")->assertNotFound();

        $this->get('/admin/listings')->assertSee('Given flat')->assertSee('Asked flat')->assertSee('Area flat')->assertDontSee('Unrelated flat')->assertDontSee('Hidden draft');
        $this->get("/admin/listings/{$given->id}")->assertOk()->assertDontSee('Owner One')->assertDontSee('9811111111')->assertDontSee('43,21,000');
        foreach ([$hidden, $draft] as $p) {
            $this->get("/admin/listings/{$p->id}")->assertNotFound();
            $this->post("/admin/leads/{$mine->id}/shortlist/{$p->id}")->assertNotFound();
            $this->get("/admin/leads/{$mine->id}/share/{$p->id}")->assertNotFound();
            $this->post('/admin/site-visits', ['lead_id' => $mine->id, 'property_id' => $p->id, 'date' => today()->addDay()->toDateString(), 'time' => '11:00', 'visit_type' => 'physical'])->assertNotFound();
            $this->post('/admin/leads', ['name' => 'Trick', 'phone' => '9811122255', 'source' => 'phone', 'requirement' => 'buy', 'property_id' => $p->id])->assertNotFound();
        }
        $this->get('/admin/search?q=flat')->assertSee('Given flat')->assertDontSee('Unrelated flat');
        $this->get('/admin/leads/match?requirement=buy')->assertDontSee('Unrelated flat');
        $this->assertSame(3, $this->get('/admin')->viewData('cards')['My properties'][0][1]);
        $this->post("/admin/leads/{$mine->id}/shortlist/{$area->id}")->assertSessionHasNoErrors();
        $this->post('/admin/site-visits', ['lead_id' => $mine->id, 'property_id' => $area->id, 'date' => today()->addDay()->toDateString(), 'time' => '11:00', 'visit_type' => 'physical'])->assertSessionHasNoErrors();

        foreach (['approvals', 'deals', 'rentals', 'rent-collection', 'owner-payouts', 'brokerage', 'commissions', 'expenses', 'advances', 'reports', 'reports/finance-summary', 'team', 'settings', 'settings/cleanup', 'listings/create', 'listings/export', 'customers/export'] as $page) {
            $this->get("/admin/$page")->assertForbidden();
        }
        $this->put("/admin/listings/{$given->id}/status", ['status' => 'inactive'])->assertForbidden();
    }
}
