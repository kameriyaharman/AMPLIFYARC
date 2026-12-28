<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Property;
use App\Models\PropertyMedia;
use App\Models\User;
use App\Services\DemoData;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Slower checks that need real commits: sample data, dashboard links, backup and clean-up. */
class DemoDataTest extends TestCase
{
    use DatabaseMigrations;

    public function test_dashboard_figures_match_their_lists_and_sample_data_can_be_removed(): void
    {
        config(['app.demo_password' => 'Sample@12345']);
        app(DemoData::class)->seed();
        foreach (PropertyMedia::all() as $media) {
            $this->assertFileExists(public_path($media->path));
            $this->assertFileExists(public_path($media->thumb));
        }
        $this->actingAs($this->admin());

        foreach (['month', 'all'] as $period) {
            $cards = $this->get("/admin?period=$period")->assertOk()->viewData('cards');
            foreach (['Properties', 'Customers and enquiries'] as $group) {
                foreach ($cards[$group] as [$label, $value, , , $url]) {
                    $data = $this->get($url)->assertOk()->original->getData();
                    $this->assertSame((int) $value, $data['items']->total(), "$label ($period) $url");
                }
            }
        }

        // The business summary follows the same rule: each figure equals the list it opens.
        $this->post('/admin/expenses', $this->money(1500, ['category' => 'Travel']));
        $this->post('/admin/advances', $this->money(21000, ['name' => 'Asha', 'phone' => '9811100011']));
        foreach (['month', 'all'] as $period) {
            [$value, $earned, $advance, $spent, $profit] = $this->get("/admin?period=$period")->viewData('cards')['Business summary'];
            $this->assertSame($value[1], inr($this->get($value[4])->original->getData()['total']));
            $this->assertSame($earned[1], inr($this->get($earned[4])->original->getData()['total']));
            $this->assertSame($advance[1], inr($this->get($advance[4])->original->getData()['totals']->sum()));
            $this->assertSame($spent[1], inr($this->get($spent[4])->original->getData()['total']));
            $this->get($profit[4])->assertOk()->assertSee($profit[1]);
        }

        $counts = fn () => collect(['customers', 'properties', 'deals', 'rent_payments', 'settings'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
        $before = $counts();
        $this->post('/admin/settings/backups')->assertSessionHas('success');
        $sql = gzdecode(Storage::disk('backups')->get(Storage::disk('backups')->files()[0]));

        // What people entered or changed stays, whatever else is removed.
        $kept = Property::where('status', 'sold')->firstOrFail();
        $kept->update(['title' => 'Our own flat', 'address' => 'Real address']);
        $sold = $kept->deals()->firstOrFail();
        Customer::findOrFail($sold->client_id)->update(['name' => 'Real buyer', 'phone' => '9876501234']);
        $mine = Property::create(['title' => 'Added by us'] + $kept->only('category_id', 'locality_id', 'city', 'address', 'listing_type', 'price', 'owner_id') + ['status' => 'available', 'is_published' => true]);

        $groups = $this->get('/admin/settings/cleanup')->assertOk()->viewData('groups');
        $chosen = collect($groups)->map(fn ($g) => $g[2]->where('remove', true)->pluck('id')->all())->all();
        $this->assertNotContains($kept->id, $chosen['properties']);
        $this->assertNotContains($mine->id, $chosen['properties']);
        $this->assertContains($sold->id, $chosen['deals']);

        $this->delete('/admin/settings/cleanup', ['confirm' => 'no', 'remove' => $chosen])->assertSessionHasErrors('confirm');
        // An administrator or a real customer cannot be named.
        $chosen['users'][] = $this->admin()->id;
        $chosen['customers'][] = $sold->client_id;
        $this->delete('/admin/settings/cleanup', ['confirm' => 'DELETE', 'remove' => $chosen])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(['Added by us', 'Our own flat'], Property::orderBy('title')->pluck('title')->all());
        $this->assertSame('available', $kept->fresh()->status);
        $this->assertTrue(Customer::where('name', 'Real buyer')->exists());
        $this->assertTrue(Customer::whereKey($kept->owner_id)->exists());
        $this->assertSame(1, User::count());
        foreach (['deals', 'leads', 'tenancies', 'rent_payments', 'brokerage_payments', 'commission_payments', 'follow_ups', 'site_visits'] as $table) {
            $this->assertSame(0, DB::table($table)->count(), $table);
        }
        foreach (['/admin', '/admin/listings', '/admin/customers', '/admin/reports/finance-summary?period=all', '/', '/admin/settings/cleanup'] as $page) {
            $this->get($page)->assertOk();
        }

        DB::unprepared($sql);
        $this->assertSame($before, $counts());
    }
}
