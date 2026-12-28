<?php

namespace Tests\Feature;

use App\Models\Brokerage;
use App\Models\DepositTransaction;
use App\Models\Payout;
use App\Models\RentDue;
use App\Models\RentPayment;
use App\Models\Tenancy;
use App\Services\DailyTasks;
use App\Services\Finance;
use App\Support\ReportFilters;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RentalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function rent(array $deal = []): Tenancy
    {
        $p = $this->property(['listing_type' => 'rent', 'price' => null, 'monthly_rent' => 30000]);
        $this->actingAs($this->admin())->post('/admin/deals', $this->rentDeal($deal + ['property_id' => $p->id]))->assertSessionHasNoErrors()->assertSessionMissing('warning');

        return Tenancy::latest('id')->firstOrFail();
    }

    private function pay(Tenancy $t, float $amount, array $extra = [])
    {
        return $this->post("/admin/rent-collection/{$t->id}/payments", $this->money($amount, $extra));
    }

    /** Workflow 2, from the confirmed deal onwards. */
    public function test_rental_deal_creates_everything_once(): void
    {
        $this->travelTo('2026-01-31 10:00');
        $t = $this->rent(['start_date' => '2026-01-31']);
        $this->assertSame('rented', $t->property->status);
        $this->assertEquals(['tenant' => 15000, 'owner' => 15000], Brokerage::pluck('amount', 'party')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([11, '2026-12-30', 330000.0], [$t->dues()->count(), $t->end_date->toDateString(), $t->agreementValue()]);
        // A due day of 31 falls on the last day of shorter months.
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31', '2026-04-30'], $t->dues()->limit(4)->get()->map(fn ($d) => $d->due_date->toDateString())->all());

        $this->pay($t, 30000)->assertSessionHasNoErrors();
        $o = Payout::firstOrFail();
        $this->assertEquals([30000, 1500, 28500], [$o->collected, $o->fee, $o->net]);
        $this->put("/admin/owner-payouts/{$o->id}", ['deductions' => 500, 'deduction_note' => 'Tap repair'])->assertSessionHasNoErrors();
        $this->post("/admin/owner-payouts/{$o->id}/payments", $this->money(28001))->assertSessionHasErrors('amount');
        $this->post("/admin/owner-payouts/{$o->id}/payments", $this->money(28000))->assertSessionHasNoErrors();
        $this->assertEquals(0, $o->refresh()->pending());
        // Rent and deposit are other people's money. Only the fee is earned.
        $this->assertEquals(1500, app(Finance::class)->figures(new ReportFilters('all'))['management_income']);
        $receipt = RentPayment::first();
        $this->get("/admin/receipts/{$receipt->id}")->assertOk()->assertSee($receipt->receipt_no);
        $this->assertStringStartsWith('%PDF', $this->get("/admin/receipts/{$receipt->id}?pdf=1")->getContent());
    }

    public function test_partial_advance_overdue_and_repeat_payments(): void
    {
        $this->travelTo('2026-03-01 10:00');
        $t = $this->rent(['start_date' => '2026-03-01']);
        $this->pay($t, 10000, ['idem_key' => 'same']);
        $this->pay($t, 10000, ['idem_key' => 'same']);
        $due = $t->dues()->first();
        $this->assertSame(['partial', 20000.0], [$due->state(), $due->balance()]);
        $this->travelTo('2026-03-04 10:00');
        $this->assertSame('partial', $due->refresh()->state(), 'within the three grace days');
        $this->travelTo('2026-03-05 10:00');
        $this->assertSame('overdue', $due->refresh()->state());
        $this->pay($t, 50000);
        $this->assertSame(['paid', 'advance', 'pending'], $t->dues()->limit(3)->get()->map->state()->all());
        $this->assertEquals(60000, RentPayment::valid()->sum('amount'));

        $this->post('/admin/payments/rent/'.RentPayment::latest('id')->value('id').'/reverse', ['reason' => 'Entered twice'])->assertSessionHas('success');
        $this->assertSame(['overdue', 'pending'], $t->dues()->limit(2)->get()->map->state()->all());
        $this->pay($t, 99999999)->assertSessionHasErrors('amount');
    }

    public function test_months_paid_earlier_and_open_ended_agreements(): void
    {
        $this->travelTo('2026-06-10 10:00');
        $t = $this->rent(['start_date' => '2026-02-05', 'duration_months' => null, 'paid_months' => 4]);
        $this->assertSame(4, $t->dues()->where('status', 'prior')->count());
        $this->assertNull($t->end_date);
        $this->travelTo('2026-09-10 10:00');
        app(DailyTasks::class)->daily();
        app(DailyTasks::class)->daily();
        $this->assertSame('2026-10-05', $t->dues()->get()->last()->period_start->toDateString());
        $this->assertSame($t->dues()->count(), $t->dues()->get()->unique(fn ($d) => $d->period_start->toDateString())->count());
        $this->assertEquals(0, app(Finance::class)->figures(new ReportFilters('all'))['rent_collected'] ?? 0);
    }

    public function test_reminders_expiry_alert_and_stop_after_payment(): void
    {
        $this->travelTo('2026-03-01 09:30');
        $t = $this->rent(['start_date' => '2026-03-01', 'duration_months' => 6]);
        $admin = $this->admin();
        $this->get('/admin/rent-reminders?tab=today')->assertSee('Tenant One');
        $link = $this->get('/admin/rent-reminders/'.$t->dues()->first()->id.'/whatsapp')->headers->get('Location');
        $this->assertStringContainsString('wa.me/919833333333', $link);
        $this->assertStringContainsString(rawurlencode('₹30,000'), $link);
        $admin->notifications()->delete();
        auth()->forgetUser(); // the scheduler runs without a signed-in user
        app(DailyTasks::class)->daily();
        $this->actingAs($admin);
        $this->assertSame(1, $admin->notifications()->count());
        $this->pay($t, 30000);
        $this->get('/admin/rent-reminders?tab=today')->assertDontSee('Tenant One');
        $this->get('/admin/rent-reminders?tab=upcoming')->assertSee('01 Apr 2026');
        $this->travelTo('2026-08-05 09:30');
        app(DailyTasks::class)->daily();
        $this->assertSame('expiring', $t->refresh()->state());
        $this->assertNotNull($t->expiry_alerted_at);
        $this->travelTo('2026-09-05 09:30');
        $this->assertSame('expired', $t->refresh()->state());
    }

    public function test_renewal_keeps_history_and_moves_the_deposit(): void
    {
        $this->travelTo('2026-01-01 10:00');
        $t = $this->rent(['start_date' => '2026-01-01', 'duration_months' => 6]);
        $this->post("/admin/rentals/{$t->id}/deposit", $this->money(60000, ['type' => 'received']))->assertSessionHasNoErrors();
        $this->pay($t, 30000);
        $this->travelTo('2026-06-25 10:00');
        $this->post("/admin/rentals/{$t->id}/renew", ['start_date' => '2026-07-01', 'monthly_rent' => 33000, 'deposit' => 66000, 'duration_months' => 11])->assertSessionHasNoErrors();
        $new = Tenancy::latest('id')->first();
        $this->assertSame(['renewed', $t->id, 60000.0, 0.0], [$t->refresh()->status, $new->previous_id, $new->depositHeld(), $t->depositHeld()]);
        $this->assertSame([11, 33000.0], [$new->dues()->count(), $new->dues()->first()->rent]);
        $this->assertSame(1, $t->payments()->count());
        $this->assertSame('rented', $new->property->status);
    }

    public function test_vacating_settles_the_deposit_and_stops_future_rent(): void
    {
        $this->travelTo('2026-01-01 10:00');
        $t = $this->rent(['start_date' => '2026-01-01']);
        $this->post("/admin/rentals/{$t->id}/deposit", $this->money(60000, ['type' => 'received']));
        $this->pay($t, 30000);
        $this->travelTo('2026-02-20 10:00');
        $this->get("/admin/rentals/{$t->id}/vacate")->assertOk();
        $this->post("/admin/rentals/{$t->id}/vacate", ['vacated_on' => '2026-02-20', 'damage' => 5000, 'adjust_rent' => 1, 'refund' => 25001])->assertSessionHasErrors('refund');
        $this->post("/admin/rentals/{$t->id}/vacate", ['vacated_on' => '2026-02-20', 'damage' => 5000, 'adjust_rent' => 1, 'refund' => 25000, 'method' => 'upi'])->assertSessionHasNoErrors();
        $this->assertSame(['vacated', 0.0], [$t->refresh()->status, $t->depositHeld()]);
        $this->assertSame([2, 9], [$t->dues()->where('status', 'paid')->count(), $t->dues()->where('status', 'cancelled')->count()]);
        $this->assertSame('inactive', $t->property->refresh()->status);
        $this->post("/admin/rentals/{$t->id}/release")->assertSessionHas('success');
        $this->assertSame('available', $t->property->refresh()->status);
        $this->assertSame(4, DepositTransaction::count());
        $this->assertSame(0, RentDue::unpaid()->count());
    }

    public function test_rent_brokerage_options_and_unmanaged_rent(): void
    {
        $t = $this->rent(['client_brokerage_type' => 'months', 'client_brokerage_value' => 1.5, 'owner_brokerage_type' => 'month2', 'manage_rent' => 0]);
        $this->assertEquals([45000, 60000], [$t->deal->client_brokerage, $t->deal->owner_brokerage]);
        $this->pay($t, 30000);
        $this->assertSame(0, Payout::count());
    }
}
