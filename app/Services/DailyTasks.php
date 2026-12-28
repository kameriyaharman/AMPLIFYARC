<?php

namespace App\Services;

use App\Models\Brokerage;
use App\Models\FollowUp;
use App\Models\Property;
use App\Models\ReminderLog;
use App\Models\RentDue;
use App\Models\SiteVisit;
use App\Models\Tenancy;
use App\Support\Options;
use Illuminate\Support\Facades\Cache;

/** Work the scheduler does. Every step can run twice on the same day without repeating an alert. */
class DailyTasks
{
    public function __construct(private RentService $rent, private WhatsApp $whatsapp) {}

    public function daily(): void
    {
        Property::where('status', 'available')->whereNull('archived_at')->whereDate('expires_at', '<', today())->get()->each->update(['status' => 'expired', 'is_published' => false]);
        Tenancy::where('status', 'active')->whereNull('duration_months')->get()->each(fn ($t) => $this->rent->generateDues($t));
        $this->rentReminders();
        $this->agreementExpiry();

        $overdue = RentDue::overdue()->with('tenancy.tenant')->get();
        if ($overdue->isNotEmpty() && $this->first('overdue-'.today()->toDateString())) {
            Notifier::toHolders('collections.record', 'circle-alert', 'Rent overdue', $overdue->count().' unpaid '.($overdue->count() === 1 ? 'month' : 'months').' worth '.inr($overdue->sum(fn ($d) => $d->balance())).'.', route('admin.collections', ['state' => 'overdue']));
        }
        $brokerage = Brokerage::outstanding()->whereHas('deal', fn ($q) => $q->where('confirmed_at', '<', now()->subDays(7)))->get();
        if ($brokerage->isNotEmpty() && today()->isMonday() && $this->first('brokerage-'.today()->toDateString())) {
            Notifier::toHolders('brokerage.record', 'hourglass', 'Brokerage pending', inr($brokerage->sum(fn ($b) => $b->pending())).' is pending from '.$brokerage->count().' parties for more than a week.', route('admin.brokerage', ['state' => 'outstanding']));
        }
    }

    private function first(string $key): bool
    {
        return Cache::add("task-$key", true, now()->addDays(3));
    }

    /** A paid month has no balance, so its reminders stop by themselves and the next month takes over. */
    public function rentReminders(): void
    {
        $dues = RentDue::unpaid()->whereDate('due_date', '>=', today())->whereDate('due_date', '<=', today()->addDays(max(array_keys(Options::REMINDER_DAYS))))
            ->whereHas('tenancy', fn ($q) => $q->where('status', 'active')->where('reminders_enabled', true))->with('tenancy.tenant')->get();
        $sent = 0;
        foreach ($dues as $due) {
            $days = (int) today()->diffInDays($due->due_date);
            if (! in_array($days, $due->tenancy->reminderDays(), true)) {
                continue;
            }
            $key = "due-{$due->id}-$days";
            if (ReminderLog::where('dedupe_key', $key)->exists()) {
                continue;
            }
            if ($this->whatsapp->apiReady()) {
                $this->whatsapp->sendReminder($due, $key);
            } else {
                ReminderLog::create(['tenancy_id' => $due->tenancy_id, 'rent_due_id' => $due->id, 'channel' => 'in_app', 'dedupe_key' => $key, 'status' => 'alerted', 'message' => $this->whatsapp->reminderText($due)]);
            }
            $sent++;
        }
        if ($sent) {
            Notifier::toHolders('reminders.view', 'bell-ring', 'Rent reminders', $this->whatsapp->apiReady() ? "$sent rent ".str('reminder')->plural($sent).' went out on WhatsApp today.' : "$sent rent ".str('reminder')->plural($sent).' to send today.', route('admin.reminders'));
        }
    }

    private function agreementExpiry(): void
    {
        Tenancy::where('status', 'active')->whereNull('expiry_alerted_at')->whereDate('end_date', '<=', today()->addDays((int) setting('expiry_alert_days')))->with('tenant', 'assignee')->get()->each(function (Tenancy $t) {
            $t->forceFill(['expiry_alerted_at' => now()])->saveQuietly();
            Notifier::toHolders('rentals.manage', 'calendar-clock', 'Agreement ending', "{$t->tenant->name}, {$t->property_title}: ends on {$t->end_date->format('d M Y')}.", route('admin.rentals.show', $t), $t->assignee?->allows('rentals.view') ? $t->assignee : null);
        });
    }

    public function minutely(): void
    {
        FollowUp::where('status', 'pending')->whereNull('reminded_at')->whereRaw('date_sub(due_at, interval remind_minutes minute) <= ?', [now()])->with('customer', 'assignee')->limit(200)->get()->each(function (FollowUp $f) {
            $f->forceFill(['reminded_at' => now()])->saveQuietly();
            Notifier::send($f->assignee, 'clock', 'Follow-up due', "{$f->customer->name} at {$f->due_at->format('g:i A, d M')}", $f->lead_id ? route('admin.leads.show', $f->lead_id) : route('admin.customers.show', $f->customer_id));
        });
        SiteVisit::open()->whereNull('reminded_at')->whereBetween('visit_at', [now(), now()->addHours(2)])->with('customer', 'property', 'assignee')->limit(200)->get()->each(function (SiteVisit $v) {
            $v->forceFill(['reminded_at' => now()])->saveQuietly();
            Notifier::send($v->assignee, 'map-pin', 'Site visit coming up', "{$v->customer->name} at {$v->property->title}, {$v->visit_at->format('g:i A')}", route('admin.visits.show', $v));
        });
    }
}
