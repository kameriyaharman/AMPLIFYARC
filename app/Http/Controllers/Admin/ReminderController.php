<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ReminderLog;
use App\Models\RentDue;
use App\Models\Tenancy;
use App\Services\WhatsApp;
use App\Support\Options;
use App\Support\Settings;
use Illuminate\Http\Request;

class ReminderController extends Controller
{
    public const TABS = ['upcoming' => 'Upcoming', 'today' => 'Due today', 'overdue' => 'Overdue', 'partial' => 'Partially paid', 'completed' => 'Completed', 'expiry' => 'Agreement expiry'];

    private function dues(string $tab)
    {
        $current = RentDue::with('tenancy.tenant', 'tenancy.property');

        return match ($tab) {
            'today' => $current->unpaid()->whereDate('due_date', today()),
            'overdue' => $current->unpaid()->whereDate('due_date', '<', today()),
            'partial' => $current->where('rent_dues.status', 'partial'),
            'completed' => $current->where('rent_dues.status', 'paid')->whereDate('paid_on', '>=', today()->startOfMonth()),
            // Only the next unpaid month of each tenancy counts as upcoming.
            default => $current->unpaid()->whereDate('due_date', '>', today())->whereHas('tenancy', fn ($q) => $q->where('status', 'active'))
                ->whereRaw('due_date = (select min(d2.due_date) from rent_dues d2 where d2.tenancy_id = rent_dues.tenancy_id and d2.status in ("pending","partial") and d2.due_date > ?)', [today()->toDateString()]),
        };
    }

    public function index(Request $request, WhatsApp $whatsapp)
    {
        $tab = isset(self::TABS[$request->input('tab')]) ? $request->input('tab') : 'upcoming';
        $counts = collect(self::TABS)->map(fn ($l, $k) => $k === 'expiry' ? Tenancy::where('status', 'active')->whereDate('end_date', '<=', today()->addDays((int) setting('expiry_alert_days')))->count() : $this->dues($k)->count());
        $term = $request->input('q');
        $data = ['tab' => $tab, 'counts' => $counts, 'apiReady' => $whatsapp->apiReady()];

        if ($tab === 'expiry') {
            $data['tenancies'] = Tenancy::where('status', 'active')->whereDate('end_date', '<=', today()->addDays((int) setting('expiry_alert_days')))->with('tenant', 'owner')
                ->when($term, fn ($q) => $q->where(fn ($w) => $w->where('property_title', 'like', "%$term%")->orWhereHas('tenant', fn ($c) => $c->search($term))))->orderBy('end_date')->paginate(20)->withQueryString();
        } else {
            $data['items'] = $this->dues($tab)->when($term, fn ($q) => $q->whereHas('tenancy', fn ($t) => $t->where('property_title', 'like', "%$term%")->orWhereHas('tenant', fn ($c) => $c->search($term))))
                ->orderBy('due_date', $tab === 'completed' ? 'desc' : 'asc')->paginate(20)->withQueryString();
            $data['last'] = ReminderLog::whereIn('rent_due_id', $data['items']->pluck('id'))->whereIn('status', ['sent', 'opened'])->selectRaw('rent_due_id, max(created_at) at')->groupBy('rent_due_id')->pluck('at', 'rent_due_id');
        }

        return view('admin.reminders', $data);
    }

    /** Opens WhatsApp with the message written out. The employee presses send. */
    public function whatsapp(RentDue $due, WhatsApp $whatsapp)
    {
        abort_if($due->balance() <= 0, 422, 'This month is already paid.');
        ReminderLog::create(['tenancy_id' => $due->tenancy_id, 'rent_due_id' => $due->id, 'channel' => 'whatsapp_link', 'status' => 'opened', 'message' => $whatsapp->reminderText($due), 'user_id' => $this->me()->id]);

        return redirect()->away($whatsapp->reminderLink($due));
    }

    public function send(RentDue $due, WhatsApp $whatsapp)
    {
        abort_unless($whatsapp->apiReady() && $due->balance() > 0, 422);
        $log = $whatsapp->sendReminder($due);

        return back()->with($log->status === 'sent' ? 'success' : 'warning', $log->status === 'sent' ? 'Reminder sent.' : "WhatsApp did not accept the message: {$log->error}");
    }

    public function preferences(Request $request, Settings $settings)
    {
        $data = $request->validate(['reminder_days' => 'nullable|array', 'reminder_days.*' => [self::in(Options::REMINDER_DAYS)], 'reminder_template' => 'required|string|max:900']);
        $settings->set(['reminder_days' => array_map('intval', $data['reminder_days'] ?? []), 'reminder_template' => $data['reminder_template']]);

        return back()->with('success', 'Reminder settings saved.');
    }
}
