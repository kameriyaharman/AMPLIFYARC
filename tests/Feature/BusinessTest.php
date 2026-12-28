<?php

namespace Tests\Feature;

use App\Models\AdvancePayment;
use App\Models\AuditLog;
use App\Models\BrokeragePayment;
use App\Models\Deal;
use App\Models\Expense;
use App\Services\Finance;
use App\Support\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Transaction value, brokerage, advances, expenses and net profit. */
class BusinessTest extends TestCase
{
    use RefreshDatabase;

    private function figures(): array
    {
        return app(Finance::class)->figures(new ReportFilters('all'));
    }

    public function test_property_value_and_advances_never_count_as_profit(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/deals', $this->saleDeal(['property_id' => $this->property()->id]));
        $deal = Deal::sole();
        $this->post("/admin/deals/{$deal->id}/submit");
        $this->post("/admin/deals/{$deal->id}/confirm")->assertSessionHasNoErrors();
        $this->post('/admin/advances', $advance = $this->money(100000, ['name' => 'Buyer One', 'phone' => '9822222222']))->assertSessionHasNoErrors();
        $this->post('/admin/advances', $advance); // the same form sent twice
        $x = $this->figures();
        $this->assertEquals([5000000, 0, 100000, 0, 0], [$x['transaction_value'], $x['brokerage_received'], $x['advances_received'], $x['expenses'], $x['net_profit']]);

        $this->post("/admin/brokerage/{$deal->brokerages()->first()->id}/payments", $this->money(50000))->assertSessionHasNoErrors();
        $this->post('/admin/expenses', $this->money(12000.50, ['category' => 'Office rent', 'remarks' => 'December']))->assertSessionHasNoErrors();
        $this->post('/admin/expenses', $this->money(3000, ['category' => 'Marketing']))->assertSessionHasNoErrors();
        $x = $this->figures();
        $this->assertEquals([5000000, 50000, 100000, 15000.50, 34999.50], [$x['transaction_value'], $x['brokerage_received'], $x['advances_received'], $x['expenses'], $x['net_profit']]);

        $tiles = $this->get('/admin?period=all')->viewData('cards')['Business summary'];
        $this->assertSame(['₹50,00,000', '₹50,000', '₹1,00,000', '₹15,000.50', '₹34,999.50'], array_column($tiles, 1));
        $this->get('/admin/reports/finance-summary?period=all')->assertSee('₹34,999.50');
        $this->get('/admin/reports/finance-summary?period=all&type=sale')->assertOk()->assertDontSee('₹34,999.50');

        // An edit and a reversal both change the profit, and both are on record.
        $rent = Expense::where('category', 'Office rent')->sole();
        $this->put("/admin/expenses/{$rent->id}", $this->money(10000, ['category' => 'Office rent']))->assertSessionHasNoErrors();
        $this->assertEquals(37000, $this->figures()['net_profit']);
        $this->post('/admin/payments/expense/'.$rent->id.'/reverse', ['reason' => 'Entered twice'])->assertSessionHasNoErrors();
        $this->assertEquals(47000, $this->figures()['net_profit']);
        $this->put("/admin/expenses/{$rent->id}", $this->money(1, ['category' => 'x']))->assertStatus(422);
        $this->assertTrue(AuditLog::where('subject_type', 'Expense')->where('action', 'updated')->exists());
        $this->post('/admin/payments/brokerage/'.BrokeragePayment::sole()->id.'/reverse', ['reason' => 'Bounced']);
        $this->assertEquals(-3000, $this->figures()['net_profit']);

        $entry = AdvancePayment::sole();
        $this->put("/admin/advances/{$entry->id}", ['state' => 'refunded', 'settled_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals([100000, 0], [$this->figures()['advances_received'], $this->figures()['advances_held']]);
    }

    public function test_dates_filter_expenses_and_bad_entries_are_refused(): void
    {
        $this->actingAs($this->admin());
        $this->post('/admin/expenses', ['paid_on' => today()->subYears(2)->toDateString()] + $this->money(700, ['category' => 'Old']));
        $this->post('/admin/expenses', $this->money(300, ['category' => 'New']));
        $this->assertEquals(300, app(Finance::class)->figures(new ReportFilters('month'))['expenses']);
        $this->assertEquals(1000, $this->figures()['expenses']);
        foreach ([['amount' => 0], ['amount' => -5], ['amount' => 'abc'], ['paid_on' => today()->addDay()->toDateString()], ['category' => ''], ['remarks' => '<script>alert(1)</script>'], ['category' => ['x']]] as $bad) {
            $this->post('/admin/expenses', $bad + $this->money(10, ['category' => 'Test']))->assertSessionHasErrors(array_key_first($bad));
        }
        $this->assertSame(2, Expense::count());
        foreach (['csv', 'xlsx', 'pdf', 'print'] as $format) {
            $this->get("/admin/expenses?format=$format")->assertOk();
            $this->get("/admin/advances?format=$format")->assertOk();
        }
    }

    public function test_only_permitted_roles_reach_expenses(): void
    {
        foreach (['agent' => 403, 'sales_executive' => 403, 'listing_manager' => 403, 'accounts_executive' => 200] as $role => $status) {
            $this->actingAs($this->employee($role));
            foreach (['/admin/expenses', '/admin/advances'] as $page) {
                $this->assertSame($status, $this->get($page)->status(), "$role $page");
            }
            $this->assertSame($status === 200 ? 302 : 403, $this->post('/admin/expenses', $this->money(5, ['category' => 'Tea']))->status(), $role);
        }
    }
}
