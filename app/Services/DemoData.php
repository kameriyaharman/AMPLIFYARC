<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\PropertyView;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sample records for trying the application out. They are made by the same services that handle real work,
 * with the clock moved back, so every total on the dashboard comes from proper records.
 * All names and numbers are invented. Mobile numbers use the 90000xxxxx pattern.
 */
class DemoData
{
    /** Photos of each sample listing, cover first. The files are free stock photos in public/demo. */
    public const PHOTOS = [
        '3 BHK apartment near 10 No. Market' => ['building-1', 'living-1', 'bedroom-1', 'kitchen-1'],
        '4 BHK garden villa in a gated colony' => ['house-1', 'living-2', 'bedroom-2', 'kitchen-2'],
        '2 BHK flat with balcony, close to the school' => ['building-2', 'living-3', 'bedroom-3', 'kitchen-3'],
        'Furnished office floor in Zone 2' => ['office-1', 'office-2', 'office-3'],
        'Independent 3 BHK house on a corner plot' => ['house-2', 'kitchen-4', 'bath-1'],
        '3 BHK family flat with covered parking' => ['building-3', 'living-4', 'bedroom-4', 'kitchen-5'],
        'Ground-floor shop on the main road' => ['shop-1'],
        '2 BHK apartment in a new tower' => ['building-4', 'living-5', 'kitchen-6', 'bath-2'],
        'Ready 3 BHK with park view' => ['building-5', 'living-6', 'bedroom-5', 'kitchen-7'],
        '1500 sq ft residential plot, east facing' => ['plot-1'],
        '1 BHK flat for a working couple' => ['building-6', 'living-7', 'bedroom-6', 'kitchen-8'],
        '2 BHK fully furnished flat' => ['building-7', 'living-8', 'bedroom-7', 'kitchen-9'],
        '3 BHK duplex with terrace garden' => ['house-3', 'living-9', 'bedroom-8', 'bath-3'],
        'Compact office near the board office square' => ['office-4', 'office-5'],
        'Double-height showroom with glass front' => ['shop-2'],
        '4 BHK house with separate entrance' => ['house-4', 'kitchen-10', 'bath-4'],
        'Independent builder floor, 3 BHK' => ['building-8', 'living-10', 'bedroom-9', 'bath-5'],
        'Commercial plot on the bypass' => ['plot-2'],
        '2 BHK flat near the lake' => ['building-9'],
        'New launch: 3 BHK row houses' => ['building-10'],
        'Office for rent above the bank' => ['office-6'],
        'Old house on a large plot' => ['house-5'],
    ];

    private const DOMAIN = '@example.com';

    private int $phone = 9000000100;

    private Carbon $today;

    private array $users = [];

    /** @var Property[] */
    private array $props = [];

    public function __construct(private LeadService $leads, private DealService $deals, private RentService $rent, private CommissionService $money, private TenancyService $tenancies, private Settings $settings) {}

    public function seed(): void
    {
        if (setting('demo_seeded') || Customer::exists() || ! config('app.demo_password')) {
            return;
        }
        $this->today = Carbon::today();
        try {
            DB::transaction(function () {
                $this->users();
                $this->properties();
                $this->closedDeals();
                $this->pipeline();
                $this->submissions();
                $this->views();
                DB::table('notifications')->where('created_at', '<', $this->today->copy()->subDays(2))->update(['read_at' => now()]);
                DB::table('audit_logs')->delete();
                $this->settings->set(['demo_data' => true, 'demo_seeded' => true]);
            });
        } finally {
            Carbon::setTestNow();
        }
        // Brings rolling agreements and listing expiry up to today, as the scheduler would have done.
        app(DailyTasks::class)->daily();
    }

    private function at(int $daysAgo, string $time = '11:00'): Carbon
    {
        $at = $this->today->copy()->subDays($daysAgo)->setTimeFromTimeString($time);
        Carbon::setTestNow($at);

        return $at->copy();
    }

    private function phone(): string
    {
        return (string) $this->phone++;
    }

    private function users(): void
    {
        $this->at(170);
        foreach ([['sales1', 'Neha Verma', 'sales_executive', 'Senior Sales Executive', 40], ['sales2', 'Arjun Tiwari', 'sales_executive', 'Sales Executive', 35], ['sales3', 'Farhan Ali', 'sales_executive', 'Sales Executive', null], ['accounts', 'Kavita Joshi', 'accounts_executive', 'Accounts Executive', null], ['listings', 'Rohit Saxena', 'listing_manager', 'Listing Manager', null]] as [$key, $name, $role, $title, $percent]) {
            $this->users[$key] = User::create(['role_id' => Role::where('slug', $role)->value('id'), 'name' => $name, 'email' => $key.self::DOMAIN, 'phone' => $this->phone(), 'designation' => $title, 'password' => config('app.demo_password'),
                'commission_type' => $percent ? 'percent' : null, 'commission_percent' => $percent]);
        }
    }

    private function properties(): void
    {
        $cat = PropertyCategory::pluck('id', 'name');
        $loc = Locality::get()->keyBy('name');
        // title, category, for, locality, amount, deposit, maintenance, bhk, bath, area, furnishing, picture, owner, days ago, featured, handled by
        $rows = [
            'flat1' => ['3 BHK apartment near 10 No. Market', 'Apartment', 'sale', 'Arera Colony', 7800000, null, null, 3, 3, 1650, 'semi', 'Suresh Agrawal', 150, false, 'sales1'],
            'villa1' => ['4 BHK garden villa in a gated colony', 'Villa', 'sale', 'Bawadia Kalan', 16500000, null, null, 4, 4, 3200, 'semi', 'Meena Rathore', 40, true, 'sales1'],
            'flat2' => ['2 BHK flat with balcony, close to the school', 'Apartment', 'rent', 'Kolar Road', 16000, 32000, 1500, 2, 2, 1050, 'semi', 'Dinesh Patel', 145, false, 'sales2'],
            'office1' => ['Furnished office floor in Zone 2', 'Office space', 'lease', 'MP Nagar', 65000, 195000, 5000, null, 2, 2100, 'full', 'Harish Lalwani', 140, false, 'sales1'],
            'house1' => ['Independent 3 BHK house on a corner plot', 'Independent house', 'sale', 'Shahpura', 11200000, null, null, 3, 3, 2100, 'unfurnished', 'Anita Dubey', 120, false, 'sales2'],
            'flat3' => ['3 BHK family flat with covered parking', 'Apartment', 'rent', 'Arera Colony', 30000, 60000, 2500, 3, 2, 1500, 'full', 'Suresh Agrawal', 125, false, 'sales1'],
            'shop1' => ['Ground-floor shop on the main road', 'Shop', 'rent', 'TT Nagar', 28000, 84000, null, null, 1, 450, 'unfurnished', 'Imran Qureshi', 118, false, 'sales3'],
            'flat4' => ['2 BHK apartment in a new tower', 'Apartment', 'sale', 'Hoshangabad Road', 4850000, null, null, 2, 2, 1120, 'unfurnished', 'Skyline Homes', 30, true, 'sales2'],
            'flat5' => ['Ready 3 BHK with park view', 'Apartment', 'sale', 'Hoshangabad Road', 6900000, null, null, 3, 3, 1580, 'semi', 'Skyline Homes', 28, false, 'sales2'],
            'plot1' => ['1500 sq ft residential plot, east facing', 'Residential plot', 'sale', 'Katara Hills', 3300000, null, null, null, null, 1500, null, 'Mahesh Soni', 60, false, 'sales3'],
            'flat6' => ['1 BHK flat for a working couple', 'Apartment', 'rent', 'Indrapuri', 9500, 19000, 800, 1, 1, 600, 'semi', 'Dinesh Patel', 18, false, 'sales3'],
            'flat7' => ['2 BHK fully furnished flat', 'Apartment', 'rent', 'Arera Colony', 26000, 52000, 2000, 2, 2, 1150, 'full', 'Pooja Nair', 12, true, 'sales1'],
            'villa2' => ['3 BHK duplex with terrace garden', 'Villa', 'rent', 'Bawadia Kalan', 38000, 76000, 2000, 3, 3, 2200, 'semi', 'Meena Rathore', 9, true, 'sales1'],
            'office2' => ['Compact office near the board office square', 'Office space', 'rent', 'MP Nagar', 22000, 66000, 2000, null, 1, 700, 'full', 'Harish Lalwani', 22, false, 'sales2'],
            'show1' => ['Double-height showroom with glass front', 'Showroom', 'lease', 'MP Nagar', 145000, 580000, 8000, null, 2, 3600, 'unfurnished', 'Imran Qureshi', 35, true, 'sales3'],
            'house2' => ['4 BHK house with separate entrance', 'Independent house', 'sale', 'Lalghati', 9400000, null, null, 4, 3, 2400, 'unfurnished', 'Ramesh Yadav', 15, false, 'sales3'],
            'floor1' => ['Independent builder floor, 3 BHK', 'Builder floor', 'sale', 'Ayodhya Bypass', 5600000, null, null, 3, 2, 1450, 'semi', 'Ramesh Yadav', 7, false, 'sales2'],
            'plot2' => ['Commercial plot on the bypass', 'Commercial plot', 'sale', 'Ayodhya Bypass', 21000000, null, null, null, null, 6000, null, 'Mahesh Soni', 5, false, 'sales1'],
        ];
        $owners = [];
        $n = 0;
        foreach ($rows as $key => [$title, $category, $type, $locality, $amount, $deposit, $maintenance, $bhk, $bath, $area, $furnishing, $owner, $days, $featured, $by]) {
            $this->at($days, '10:15');
            $sale = $type === 'sale';
            $owners[$owner] ??= $this->leads->customer($owner, $this->phone(), Str::slug($owner, '.').self::DOMAIN, [$owner === 'Skyline Homes' ? 'builder' : ($sale ? 'seller' : 'owner')], 'manual');
            $owners[$owner]->addTypes($sale ? 'seller' : 'owner');
            $place = $loc[$locality];
            $n++;
            $p = Property::create([
                'title' => $title, 'category_id' => $cat[$category], 'listing_type' => $type, 'owner_id' => $owners[$owner]->id, 'address' => 'Sector '.($n % 6 + 1).', '.$locality, 'locality_id' => $place->id, 'city' => 'Bhopal', 'pincode' => '4620'.str_pad((string) (10 + $n), 2, '0', STR_PAD_LEFT),
                'lat' => $place->lat + (($n * 37) % 13 - 6) / 1500, 'lng' => $place->lng + (($n * 53) % 11 - 5) / 1500,
                'price' => $sale ? $amount : null, 'min_price' => $sale ? round($amount * 0.94, -4) : round($amount * 0.93, -2), 'monthly_rent' => $sale ? null : $amount, 'deposit' => $deposit, 'maintenance' => $maintenance,
                'bhk' => $bhk, 'bathrooms' => $bath, 'balconies' => $bhk ? min(3, $bhk) : null, 'area' => $area, 'carpet_area' => $bhk ? round($area * 0.78) : null, 'floor' => str_contains($category, 'Apartment') ? (string) ($n % 7 + 1) : null, 'total_floors' => $category === 'Apartment' ? 9 : ($bhk ? 2 : null),
                'facing' => ['east', 'north', 'west', 'north_east'][$n % 4], 'age_years' => str_contains($category, 'plot') ? null : $n % 8, 'furnishing' => $furnishing, 'construction_status' => str_contains($category, 'plot') ? null : 'ready', 'possession' => $n % 3 ? 'immediate' : '3_months', 'parking' => $bhk ? 1 + $n % 2 : 0,
                'amenities' => str_contains($category, 'plot') ? ['Water supply'] : array_values(array_unique([['Lift', 'Security', 'Power backup', 'Garden', 'CCTV'][$n % 5], 'Water supply', ['Gymnasium', 'Play area', 'Visitor parking', 'Fire safety'][$n % 4], 'Power backup'])),
                'description' => "$title in $locality, Bhopal. ".($bhk ? "A bright $bhk BHK home with $bath bathrooms and good cross ventilation. " : 'A well-connected location with easy road access. ')."Markets, schools and public transport are close by.\n\nThis is a sample listing created for testing.",
                'status' => 'available', 'is_published' => true, 'is_featured' => $featured, 'published_at' => now(), 'expires_at' => $this->today->copy()->addDays(70), 'assigned_to' => $this->users[$by]->id, 'created_by' => $this->users['listings']->id,
            ]);
            $this->photos($p);
            $this->props[$key] = $p;
        }
        $this->props['house2']->update(['status' => 'expired', 'is_published' => false, 'expires_at' => $this->today->copy()->subDays(3)]);
    }

    private function photos(Property $p): void
    {
        foreach (self::PHOTOS[$p->title] as $i => $file) {
            $p->media()->create(['type' => 'photo', 'path' => "demo/$file.webp", 'thumb' => "demo/$file-thumb.webp", 'sort' => $i]);
        }
    }

    private function lead(int $days, string $name, string $source, ?string $property, string $by, array $more = []): Lead
    {
        $this->at($days, sprintf('%02d:%02d', 9 + $days % 9, $days * 7 % 60));

        return $this->leads->capture($more + [
            'name' => $name, 'phone' => $this->phone(), 'email' => Str::slug($name, '.').self::DOMAIN, 'property_id' => $property ? $this->props[$property]->id : null, 'source' => $source,
            'assigned_to' => $this->users[$by]->id, 'message' => $property ? 'Is this still available? Please share more details.' : null,
        ]);
    }

    private function visited(Lead $lead, string $property, int $days, string $feedback, int $rating = 4): void
    {
        $this->at($days + 2, '12:00');
        $visit = $this->leads->scheduleVisit($lead, $this->props[$property], $this->today->copy()->subDays($days)->setTime(16, 0));
        $this->at($days, '17:10');
        $visit->update(['status' => 'completed', 'completed_at' => now(), 'customer_feedback' => $feedback, 'rating' => $rating]);
        Activity::log('visit', "Visited {$this->props[$property]->title}. Feedback: $feedback", $lead, propertyId: $visit->property_id);
        $this->leads->advance($lead->refresh(), 'site_visit_completed');
    }

    private function pay(float $amount, int $days, string $method = 'upi'): array
    {
        $at = $this->at($days, '15:30');

        return ['amount' => $amount, 'paid_on' => $at->toDateString(), 'method' => $method, 'reference' => strtoupper(Str::random(10)), 'idem_key' => (string) Str::uuid()];
    }

    private function deal(Lead $lead, string $property, int $days, array $data): Deal
    {
        $this->at($days, '13:00');
        $p = $this->props[$property]->refresh();
        $deal = $this->deals->save($data + [
            'type' => $p->isRental() ? 'rent' : 'sale', 'property_id' => $p->id, 'lead_id' => $lead->id, 'stage' => 'agreement_completed', 'idem_key' => (string) Str::uuid(), 'asking_price' => $p->amount(), 'assigned_to' => $lead->assigned_to,
            'client_brokerage_type' => $p->isRental() ? 'days15' : 'percent', 'client_brokerage_value' => $p->isRental() ? null : 1, 'owner_brokerage_type' => $p->isRental() ? 'days15' : 'percent', 'owner_brokerage_value' => $p->isRental() ? null : 1,
        ]);
        $this->deals->confirm($deal);

        return $deal->refresh();
    }

    private function rental(string $property, string $tenant, string $source, string $by, int $start, ?int $months, bool $managed, array $months_paid, array $more = []): Deal
    {
        $lead = $this->lead($start + 9, $tenant, $source, $property, $by);
        $this->visited($lead, $property, $start + 5, 'Liked the place and is ready to move in.', 5);
        $p = $this->props[$property];
        $from = $this->today->copy()->subDays($start);
        $deal = $this->deal($lead, $property, $start + 1, $more + [
            'monthly_rent' => $p->monthly_rent, 'deposit' => $p->deposit, 'maintenance' => $p->maintenance, 'start_date' => $from->toDateString(), 'duration_months' => $months, 'due_day' => 5, 'first_due_date' => $from->toDateString(),
            'manage_rent' => $managed, 'fee_type' => $managed ? 'percent' : null, 'fee_value' => $managed ? 5 : null,
        ]);
        $t = $deal->tenancy;
        $t->update(['kyc_status' => 'verified', 'police_verification' => $start > 60 ? 'verified' : 'submitted']);
        if ($p->deposit) {
            $this->tenancies->deposit($t, ['type' => 'received'] + $this->pay($p->deposit, $start, 'bank'));
        }
        foreach ($t->dues()->get() as $i => $due) {
            $part = $months_paid[$i] ?? 0;
            $daysAgo = (int) $due->due_date->diffInDays($this->today, false);
            if (! $part || $daysAgo < 0) {
                continue;
            }
            $this->rent->receive($t, ['rent_due_id' => $due->id] + $this->pay(round($due->amount * $part), max(0, $daysAgo - $i % 3), $i % 2 ? 'bank' : 'upi'));
            $payout = $due->refresh()->payout;
            if ($payout && $daysAgo > 25) {
                $this->rent->payOwner($payout, $this->pay($payout->net, $daysAgo - 5, 'bank'));
            }
        }

        return $deal;
    }

    private function closedDeals(): void
    {
        // A flat sold with all brokerage received and the executive mostly paid.
        $lead = $this->lead(140, 'Vikram Chouhan', 'website', 'flat1', 'sales1', ['budget_max' => 8000000]);
        $this->visited($lead, 'flat1', 130, 'Very happy with the location. Wants to discuss the price.', 5);
        $deal = $this->deal($lead, 'flat1', 112, ['final_price' => 7500000, 'negotiated_price' => 7500000, 'token_amount' => 200000, 'sale_date' => $this->today->copy()->subDays(112)->toDateString(), 'registration_date' => $this->today->copy()->subDays(95)->toDateString()]);
        foreach ($deal->brokerages as $b) {
            $this->money->receive($b, $this->pay($b->amount, 94, 'bank'));
        }
        $this->money->pay($deal->commission->refresh(), $this->pay(40000, 80, 'bank'));
        $this->deals->setStage($deal, 'closed');

        // A house sold recently with part of the brokerage still to come.
        $lead = $this->lead(55, 'Sunita Kaur', 'referral', 'house1', 'sales2', ['budget_max' => 11500000]);
        $this->visited($lead, 'house1', 44, 'Good size. Asked about loan options.');
        $deal = $this->deal($lead, 'house1', 14, ['final_price' => 10800000, 'negotiated_price' => 10900000, 'token_amount' => 500000, 'sale_date' => $this->today->copy()->subDays(14)->toDateString()]);
        $this->money->receive($deal->brokerages->firstWhere('party', 'buyer'), $this->pay(108000, 10));
        $this->money->receive($deal->brokerages->firstWhere('party', 'seller'), $this->pay(50000, 6, 'cheque'));

        $d = $this->rental('flat2', 'Rahul Deshmukh', 'phone', 'sales2', 128, 11, true, [1, 1, 1, 1, 0]);
        foreach ($d->brokerages as $b) {
            $this->money->receive($b, $this->pay($b->amount, 120));
        }
        $d = $this->rental('office1', 'Brightpath Consultants', 'google_ads', 'sales1', 100, 36, true, [1, 1, 1, 0.5]);
        foreach ($d->brokerages as $b) {
            $this->money->receive($b, $this->pay($b->amount, 92, 'bank'));
        }
        $d = $this->rental('flat3', 'Ankit Mishra', 'website', 'sales1', 72, 11, true, [1, 1, 1]);
        $this->money->receive($d->brokerages->firstWhere('party', 'tenant'), $this->pay(15000, 66));
        $this->rental('shop1', 'Zoya Fabrics', 'walk_in', 'sales3', 48, null, false, [1, 0]);

        // An older agreement on a property outside the website, about to end.
        $this->at(20, '12:30');
        $start = $this->today->copy()->subMonthsNoOverflow(11)->addDays(17);
        $deal = $this->deals->save([
            'type' => 'rent', 'property_title' => '2 BHK flat, Green Residency', 'property_address' => 'Indrapuri, Bhopal', 'owner_name' => 'Leela Menon', 'owner_phone' => $this->phone(), 'client_name' => 'Sameer Khan', 'client_phone' => $this->phone(), 'assigned_to' => $this->users['sales3']->id, 'stage' => 'agreement_completed',
            'monthly_rent' => 14000, 'deposit' => 28000, 'start_date' => $start->toDateString(), 'duration_months' => 11, 'due_day' => 10, 'first_due_date' => $start->toDateString(), 'paid_months' => 10, 'manage_rent' => false,
            'client_brokerage_type' => 'waived', 'owner_brokerage_type' => 'fixed', 'owner_brokerage_value' => 5000, 'idem_key' => (string) Str::uuid(),
        ]);
        $this->deals->confirm($deal);
    }

    private function pipeline(): void
    {
        $rows = [
            [46, 'Nikhil Bansal', 'facebook', 'villa1', 'sales1', 'interested', ['budget_max' => 17000000]], [41, 'Priya Sharma', 'instagram', 'flat4', 'sales2', 'lost', ['budget_max' => 4500000]], [38, 'Gaurav Jain', 'portal', 'plot1', 'sales3', 'contacted', ['budget_max' => 3500000]],
            [34, 'Shalini Gupta', 'website', 'flat5', 'sales2', 'interested', ['budget_max' => 7000000, 'needs_home_loan' => true]], [30, 'Mohit Arora', 'whatsapp', 'villa1', 'sales1', 'not_interested', []], [26, 'Deepa Iyer', 'website', 'show1', 'sales3', 'interested', ['budget_max' => 150000]],
            [21, 'Karan Singh', 'website', 'flat4', 'sales2', 'contacted', ['budget_max' => 5000000]], [16, 'Ritu Pandey', 'phone', null, 'sales3', 'contacted', ['requirement' => 'rent', 'bhk' => 2, 'budget_max' => 18000, 'category' => 'Apartment', 'message' => 'Needs a 2 BHK before the end of the month.']],
            [11, 'Abhishek Rao', 'website', 'flat7', 'sales1', 'interested', ['budget_max' => 28000]], [8, 'Tanvi Shah', 'walk_in', null, 'sales1', 'interested', ['requirement' => 'rent', 'bhk' => 2, 'budget_max' => 30000, 'category' => 'Apartment', 'message' => 'Walk-in. Wants a 2 BHK within ₹30,000.']],
            [5, 'Yusuf Pathan', 'website', 'villa2', 'sales1', 'new', ['budget_max' => 40000]], [3, 'Manisha Kulkarni', 'google_ads', 'flat5', 'sales2', 'new', ['budget_max' => 7200000]], [2, 'Ashok Meena', 'website', 'plot2', 'sales1', 'new', []], [1, 'Swati Bhatt', 'website', 'flat6', 'sales3', 'new', ['budget_max' => 10000]], [1, 'Nitin Goyal', 'instagram', 'floor1', 'sales2', 'new', ['budget_max' => 5500000]],
        ];
        $cat = PropertyCategory::pluck('id', 'name');
        $made = [];
        foreach ($rows as [$days, $name, $source, $property, $by, $status, $more]) {
            if (isset($more['category'])) {
                $more['category_id'] = $cat[$more['category']];
                unset($more['category']);
            }
            $lead = $made[$name] = $this->lead($days, $name, $source, $property, $by, $more);
            if ($status !== 'new') {
                $this->at(max(0, $days - 1), '16:20');
                Activity::log('call', 'Spoke on the phone. Explained the details and answered questions.', $lead);
                $this->leads->advance($lead->refresh(), 'contacted');
                if ($status !== 'contacted') {
                    $this->leads->setStatus($lead, $status, ['lost' => 'Bought elsewhere', 'not_interested' => 'Not planning to buy this year'][$status] ?? null);
                }
            }
        }

        // An open sale on the way to closing, and one deal waiting for approval.
        $this->visited($made['Nikhil Bansal'], 'villa1', 20, 'Loved the garden. Asked for a better price.', 5);
        $this->at(12, '14:00');
        $this->deals->save(['type' => 'sale', 'property_id' => $this->props['villa1']->id, 'lead_id' => $made['Nikhil Bansal']->id, 'stage' => 'negotiation', 'asking_price' => 16500000, 'negotiated_price' => 15800000, 'client_brokerage_type' => 'percent', 'client_brokerage_value' => 1, 'owner_brokerage_type' => 'percent', 'owner_brokerage_value' => 1.5, 'idem_key' => (string) Str::uuid()]);
        $this->visited($made['Shalini Gupta'], 'flat5', 13, 'Happy with the flat. Loan is approved.', 4);
        $this->at(2, '17:45');
        $deal = $this->deals->save(['type' => 'sale', 'property_id' => $this->props['flat5']->id, 'lead_id' => $made['Shalini Gupta']->id, 'stage' => 'token_received', 'asking_price' => 6900000, 'negotiated_price' => 6750000, 'final_price' => 6750000, 'token_amount' => 100000, 'sale_date' => $this->today->toDateString(), 'client_brokerage_type' => 'percent', 'client_brokerage_value' => 1, 'owner_brokerage_type' => 'percent', 'owner_brokerage_value' => 1, 'idem_key' => (string) Str::uuid()]);
        $this->deals->submit($deal);

        $this->visited($made['Deepa Iyer'], 'show1', 9, 'Space is right. Wants a longer lock-in.', 4);
        $this->at(1, '12:00');
        $this->leads->scheduleVisit($made['Abhishek Rao'], $this->props['flat7'], $this->today->copy()->addDay()->setTime(11, 0), ['needs_pickup' => true, 'pickup_address' => 'Rani Kamlapati station']);
        $this->leads->scheduleVisit($made['Tanvi Shah'], $this->props['flat7'], $this->today->copy()->addDays(2)->setTime(17, 0));
        $this->leads->scheduleVisit($made['Karan Singh'], $this->props['flat4'], $this->today->copy()->addDays(3)->setTime(12, 0), ['visit_type' => 'virtual', 'source' => 'website']);

        $follow = function (string $who, int $days, string $time, string $note, ?string $done = null) use ($made) {
            $lead = $made[$who]->refresh();
            $this->at(max(1, $days + 2), '10:00');
            $f = FollowUp::create(['customer_id' => $lead->customer_id, 'lead_id' => $lead->id, 'assigned_to' => $lead->assigned_to, 'type' => 'call', 'due_at' => $this->today->copy()->subDays($days)->setTimeFromTimeString($time), 'notes' => $note, 'created_by' => $lead->assigned_to]);
            if ($done) {
                $this->at($days, '18:00');
                $f->update(['status' => 'completed', 'outcome' => $done, 'completed_at' => now()]);
            }
        };
        $follow('Gaurav Jain', 30, '11:00', 'Share the plot papers', 'Papers shared. Will visit with family.');
        $follow('Deepa Iyer', 19, '15:00', 'Ask about the lock-in period', 'Prefers a five-year lock-in.');
        $follow('Nikhil Bansal', 6, '12:00', 'Counter offer from the seller', 'Offered ₹1.58 crore.');
        $follow('Gaurav Jain', 2, '16:00', 'Fix a day for the plot visit');
        $follow('Ritu Pandey', 0, '17:30', 'Suggest 2 BHK options on Kolar Road');
        $follow('Karan Singh', 0, '18:30', 'Confirm the virtual visit');
        $follow('Tanvi Shah', -1, '10:30', 'Send photos before the visit');
        $follow('Nikhil Bansal', -2, '13:00', 'Seller will confirm the final price');
    }

    private function submissions(): void
    {
        $cat = PropertyCategory::pluck('id', 'name');
        $loc = Locality::pluck('id', 'name');
        foreach ([[4, '2 BHK flat near the lake', 'Apartment', 'rent', 'Shahpura', 18000, 2, 980, 'Girish Kapoor', 'owner', 'pending', null], [2, 'New launch: 3 BHK row houses', 'Villa', 'sale', 'Katara Hills', 7200000, 3, 1800, 'Prakriti Builders', 'builder', 'pending', null], [1, 'Office for rent above the bank', 'Office space', 'rent', 'Indrapuri', 24000, null, 900, 'Alok Sinha', 'agent', 'pending', null], [6, 'Old house on a large plot', 'Independent house', 'sale', 'TT Nagar', 13500000, 5, 3000, 'Usha Trivedi', 'owner', 'changes_requested', 'Please add clear photos of the front and the registry copy.']] as [$days, $title, $category, $type, $locality, $amount, $bhk, $area, $owner, $who, $state, $note]) {
            $this->at($days, '19:20');
            $customer = $this->leads->customer($owner, $this->phone(), Str::slug($owner, '.').self::DOMAIN, [$who === 'owner' ? ($type === 'sale' ? 'seller' : 'owner') : $who], 'website');
            $p = Property::create([
                'title' => $title, 'category_id' => $cat[$category], 'listing_type' => $type, 'owner_id' => $customer->id, 'address' => "Main road, $locality", 'locality_id' => $loc[$locality], 'city' => 'Bhopal', 'price' => $type === 'sale' ? $amount : null, 'monthly_rent' => $type === 'sale' ? null : $amount, 'deposit' => $type === 'sale' ? null : $amount * 2,
                'bhk' => $bhk, 'bathrooms' => $bhk ? 2 : 1, 'area' => $area, 'furnishing' => 'semi', 'construction_status' => 'ready', 'possession' => 'immediate', 'amenities' => ['Water supply', 'Security'], 'description' => 'Sample submission for testing the approval steps.',
                'status' => 'pending', 'review_state' => $state, 'review_note' => $note, 'submitted_via' => 'website', 'submitter_type' => $who, 'submission_token' => Str::random(48),
            ]);
            $this->photos($p);
            Activity::log('property', "Submitted {$p->title} ({$p->code}) through the website.", customerId: $customer->id, propertyId: $p->id);
            if ($state === 'pending') {
                Notifier::toHolders('approvals.manage', 'square-check-big', 'New property submitted', "$title, by $owner", route('admin.approvals.show', $p));
            }
        }
    }

    private function views(): void
    {
        foreach (array_values($this->props) as $n => $p) {
            $age = min(45, (int) $p->created_at->diffInDays($this->today));
            $total = 0;
            for ($d = $age; $d >= 1; $d--) {
                $count = ($n * 7 + $d * 5) % 9;
                if ($count) {
                    PropertyView::create(['property_id' => $p->id, 'viewed_on' => $this->today->copy()->subDays($d), 'count' => $count]);
                    $total += $count;
                }
            }
            Property::whereKey($p->id)->toBase()->update(['views' => $total]);
        }
    }

    /** Removes every business record and the sample employees. Settings, roles, lists and real accounts stay. */
    public function clear(User $keeper): void
    {
        foreach (['public_files' => ['properties'], 'private_files' => ['properties', 'customers', 'deals', 'tenancies']] as $disk => $folders) {
            foreach ($folders as $folder) {
                Storage::disk($disk)->deleteDirectory($folder);
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach (['reminder_logs', 'payout_payments', 'payouts', 'rent_allocations', 'rent_payments', 'rent_dues', 'deposit_transactions', 'tenancies', 'commission_payments', 'commissions', 'brokerage_payments', 'brokerages', 'deals', 'documents', 'notifications', 'audit_logs', 'saved_searches', 'saved_properties', 'site_visits', 'follow_ups', 'activities', 'lead_property', 'leads', 'property_views', 'property_media', 'properties', 'customers', 'otp_codes'] as $table) {
                DB::table($table)->truncate();
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }
        User::where('email', 'like', '%'.self::DOMAIN)->whereKeyNot($keeper->id)->get()->each->delete();
        $this->settings->set(['demo_data' => false]);
        AuditLog::record('sample_data_removed', label: '');
    }
}
