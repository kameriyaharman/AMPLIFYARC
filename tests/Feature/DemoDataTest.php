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

        $counts = fn () => collect(['customers', 'properties', 'deals', 'rent_payments', 'settings'])->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
        $before = $counts();
        $this->post('/admin/settings/backups')->assertSessionHas('success');
        $sql = gzdecode(Storage::disk('backups')->get(Storage::disk('backups')->files()[0]));

        $this->delete('/admin/settings/demo', ['confirm' => 'no'])->assertSessionHasErrors('confirm');
        $this->delete('/admin/settings/demo', ['confirm' => 'DELETE'])->assertRedirect();
        $this->assertSame([0, 0, 1], [Customer::count(), Property::count(), User::count()]);
        $this->get('/admin')->assertOk();

        DB::unprepared($sql);
        $this->assertSame($before, $counts());
    }
}
