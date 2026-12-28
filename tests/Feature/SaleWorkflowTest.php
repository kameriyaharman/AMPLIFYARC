<?php

namespace Tests\Feature;

use App\Models\Brokerage;
use App\Models\BrokeragePayment;
use App\Models\Commission;
use App\Models\CommissionPayment;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\Property;
use App\Models\SiteVisit;
use App\Services\Finance;
use App\Support\ReportFilters;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleWorkflowTest extends TestCase
{
    use RefreshDatabase;

    /** Workflow 1: enquiry, assignment, visit, deal, approval, brokerage, commission, reports. */
    public function test_enquiry_becomes_a_confirmed_sale(): void
    {
        $sales = $this->employee('sales_executive');
        $admin = $this->admin();
        $p = $this->property();

        $this->post('/enquire', ['name' => 'Buyer One', 'phone' => '+91 98222 22222', 'property_id' => $p->id, 'requirement' => 'buy', 'budget_max' => 5200000])->assertSessionHas('success');
        $lead = Lead::firstOrFail();
        $this->assertSame([$sales->id, 'new', 'website', '9822222222'], [$lead->assigned_to, $lead->status, $lead->source, $lead->customer->phone]);
        $this->assertSame(1, $sales->notifications()->count());

        $this->actingAs($sales)->post("/admin/leads/{$lead->id}/activity", ['kind' => 'call', 'body' => 'Wants to see it'])->assertSessionHasNoErrors();
        $this->assertSame('contacted', $lead->refresh()->status);
        $this->post('/admin/site-visits', ['lead_id' => $lead->id, 'property_id' => $p->id, 'date' => today()->addDay()->toDateString(), 'time' => '11:00', 'visit_type' => 'physical'])->assertSessionHasNoErrors();
        $visit = SiteVisit::firstOrFail();
        $this->assertSame('site_visit_scheduled', $lead->refresh()->status);
        $this->travelTo(today()->addDay()->setTime(12, 0));
        $this->put("/admin/site-visits/{$visit->id}/complete", ['customer_feedback' => 'Loved it', 'outcome' => 'negotiation'])->assertSessionHasNoErrors();
        $this->assertSame('negotiation', $lead->refresh()->status);

        // The executive submits; "confirm" from someone without approval rights must not confirm.
        $this->post('/admin/deals', $this->saleDeal(['property_id' => $p->id, 'lead_id' => $lead->id, 'then' => 'confirm']))->assertSessionHasNoErrors();
        $deal = Deal::firstOrFail();
        $this->assertNotSame('confirmed', $deal->approval);
        $this->post("/admin/deals/{$deal->id}/submit");
        $this->post("/admin/deals/{$deal->id}/confirm")->assertForbidden();
        $this->assertSame('pending', $deal->refresh()->approval);
        $this->assertNotSame('sold', $p->refresh()->status);

        $this->actingAs($admin)->post("/admin/deals/{$deal->id}/confirm")->assertSessionHasNoErrors();
        $this->assertSame(['confirmed', 'sold', 'converted'], [$deal->refresh()->approval, $p->refresh()->status, $lead->refresh()->status]);
        $this->assertSame(0, Property::listed()->count());
        $this->assertEquals(['buyer' => 50000.0, 'seller' => 50000.0], Brokerage::pluck('amount', 'party')->map(fn ($v) => (float) $v)->all());

        foreach (Brokerage::all() as $b) {
            $this->post("/admin/brokerage/{$b->id}/payments", $this->money(50000))->assertSessionHasNoErrors();
        }
        // 40% of the one lakh received goes to the executive.
        $c = Commission::firstOrFail();
        $this->assertEquals([40000, 40000, $sales->id], [$c->expected, $c->earned, $c->user_id]);
        $x = app(Finance::class)->figures(new ReportFilters('all'));
        $this->assertEquals([100000, 100000, 40000], [$x['brokerage_received'], $x['net_profit'], $x['commission_earned']]);
        $this->get('/admin/reports/finance-summary?period=all')->assertOk();
        $this->post("/admin/deals/{$deal->id}/confirm");
        $this->assertSame(2, Brokerage::count());
    }

    public function test_partial_brokerage_earns_commission_in_proportion_and_can_be_reversed(): void
    {
        $sales = $this->employee('sales_executive');
        $this->actingAs($this->admin())->post('/admin/deals', $this->saleDeal(['property_id' => $this->property()->id, 'assigned_to' => $sales->id]))->assertSessionHasNoErrors();
        $b = Brokerage::where('party', 'buyer')->firstOrFail();
        $this->post("/admin/brokerage/{$b->id}/payments", $same = $this->money(20000));
        $this->post("/admin/brokerage/{$b->id}/payments", $same);
        $this->assertSame([20000.0, 'partial'], [(float) $b->refresh()->received, $b->status]);
        $c = Commission::firstOrFail();
        $this->assertEquals(8000, $c->earned);
        $this->post("/admin/brokerage/{$b->id}/payments", $this->money(30001))->assertSessionHasErrors('amount');
        $this->post("/admin/commissions/{$c->id}/payments", $this->money(9000))->assertSessionHasErrors('amount');
        $this->post("/admin/commissions/{$c->id}/payments", $this->money(3000))->assertSessionHasNoErrors();

        $undo = '/admin/payments/brokerage/'.BrokeragePayment::value('id').'/reverse';
        // Commission already paid out of this money has to be reversed first.
        $this->post($undo, ['reason' => 'Cheque bounced'])->assertSessionHasErrors();
        $this->post('/admin/payments/commission/'.CommissionPayment::value('id').'/reverse', ['reason' => 'Cheque bounced'])->assertSessionHas('success');
        $this->post($undo, ['reason' => 'Cheque bounced'])->assertSessionHas('success');
        $this->assertSame([0.0, 'pending'], [(float) $b->refresh()->received, $b->status]);
        $this->assertEquals(0, $c->refresh()->earned);
        $this->assertSame(1, BrokeragePayment::count());
    }

    public function test_new_defaults_do_not_change_confirmed_deals(): void
    {
        $sales = $this->employee('sales_executive');
        $this->actingAs($this->admin())->post('/admin/deals', $this->saleDeal(['property_id' => $this->property()->id, 'assigned_to' => $sales->id]));
        app(Settings::class)->set(['commission_percent' => 10, 'buyer_brokerage_percent' => 5]);
        $b = Brokerage::where('party', 'buyer')->first();
        $this->post("/admin/brokerage/{$b->id}/payments", $this->money(50000));
        $this->assertEquals([50000, 20000], [$b->refresh()->amount, Commission::first()->earned]);
    }

    public function test_unlisted_property_fixed_custom_and_waived_brokerage(): void
    {
        $this->actingAs($this->admin())->post('/admin/deals', $this->saleDeal(['property_title' => 'Old bungalow', 'client_brokerage_type' => 'fixed', 'client_brokerage_value' => 25000, 'owner_brokerage_type' => 'waived', 'owner_brokerage_value' => null]))->assertSessionHasNoErrors();
        $d = Deal::firstOrFail();
        $this->assertSame('confirmed', $d->approval);
        $this->assertEquals([25000, 0], [$d->client_brokerage, $d->owner_brokerage]);
    }

    public function test_same_form_sent_twice_creates_one_deal(): void
    {
        $data = $this->saleDeal(['property_id' => $this->property()->id]);
        $this->actingAs($this->admin())->post('/admin/deals', $data);
        $this->post('/admin/deals', $data);
        $this->assertSame([1, 2], [Deal::count(), Brokerage::count()]);
        // A sold property cannot be sold again.
        $this->post('/admin/deals', $this->saleDeal(['property_id' => $data['property_id'], 'client_phone' => '9844444444']));
        $this->assertSame(1, Deal::confirmed()->count());
    }

    public function test_cancelling_a_wrong_deal_puts_the_property_back(): void
    {
        $p = $this->property();
        $this->actingAs($this->admin())->post('/admin/deals', $this->saleDeal(['property_id' => $p->id]));
        $this->post('/admin/deals/'.Deal::value('id').'/cancel', ['reason' => 'Wrong flat'])->assertSessionHasNoErrors();
        $this->assertSame('available', $p->refresh()->status);
        $this->assertSame(0, Brokerage::where('status', '!=', 'cancelled')->count());
    }

    /** Workflow 4: a walk-in customer. */
    public function test_walk_in_requirement_finds_matching_rentals(): void
    {
        $sales = $this->employee('sales_executive');
        $fits = $this->property(['title' => 'Fits', 'listing_type' => 'rent', 'price' => null, 'monthly_rent' => 28000]);
        $this->property(['title' => 'Too costly', 'listing_type' => 'rent', 'price' => null, 'monthly_rent' => 60000]);
        $this->property(['title' => 'Only for sale']);
        $this->actingAs($sales)->get('/admin/leads/match?'.http_build_query(['requirement' => 'rent', 'bhk' => 2, 'budget_max' => 30000, 'category_id' => $fits->category_id]))->assertOk()->assertSee('Fits')->assertDontSee('Too costly')->assertDontSee('Only for sale');
        $this->post('/admin/leads', ['name' => 'Walk In', 'phone' => '9855555555', 'source' => 'walk_in', 'requirement' => 'rent', 'bhk' => 2, 'budget_max' => 30000, 'shortlist' => [$fits->id]])->assertSessionHasNoErrors();
        $lead = Lead::firstOrFail();
        $this->assertSame([$sales->id, 1], [$lead->assigned_to, $lead->shortlist()->count()]);
        $this->assertStringContainsString('wa.me/919855555555', $this->get("/admin/leads/{$lead->id}/share/{$fits->id}")->headers->get('Location'));
    }

    public function test_same_phone_is_one_customer_with_many_roles(): void
    {
        $p = $this->property();
        foreach (['9866666666', '+919866666666', '09866666666'] as $phone) {
            $this->post('/enquire', ['name' => 'Same Person', 'phone' => $phone, 'property_id' => $p->id]);
        }
        $this->assertSame(1, Customer::where('phone', '9866666666')->count());
    }
}
