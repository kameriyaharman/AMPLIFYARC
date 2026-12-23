<?php

namespace Tests\Feature;

use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\SiteVisit;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    /** Workflow 3: an owner's property goes from submission to the website. */
    public function test_owner_submission_review_and_publishing(): void
    {
        Storage::fake('public_files');
        Storage::fake('private_files');
        $form = ['title' => 'Sunny 3 BHK', 'listing_type' => 'rent', 'category_id' => PropertyCategory::value('id'), 'address' => '12 Hidden Lane', 'city' => 'Bhopal', 'monthly_rent' => 25000, 'owner_name' => 'Private Owner', 'owner_phone' => '9877777777', 'submitter_type' => 'owner', 'consent' => 1, 'photos' => [UploadedFile::fake()->image('a.jpg', 1600, 1200)], 'documents' => [UploadedFile::fake()->create('deed.pdf', 50, 'application/pdf')]];
        $this->post('/post-property', $form)->assertSessionHasNoErrors()->assertRedirect();
        $p = Property::firstOrFail();
        $this->assertSame(['pending', false, 1, 1], [$p->review_state, $p->is_published, $p->media()->count(), $p->documents()->count()]);
        $this->get('/properties')->assertDontSee('Sunny 3 BHK');
        $this->get($p->publicUrl())->assertNotFound();

        $manager = $this->employee('listing_manager');
        $this->actingAs($manager)->get('/admin/approvals')->assertSee('Sunny 3 BHK');
        $this->put("/admin/approvals/{$p->id}", ['action' => 'changes', 'note' => 'Add the area'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get("/my-property/{$p->submission_token}/edit")->assertOk()->assertSee('Add the area');
        $this->put("/my-property/{$p->submission_token}", ['area' => 1400] + collect($form)->except('photos', 'documents')->all())->assertSessionHasNoErrors();
        $this->actingAs($manager)->put("/admin/approvals/{$p->id}", ['action' => 'approve'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/properties')->assertSee('Sunny 3 BHK');
        // The owner and the exact address stay private.
        $this->get($p->refresh()->publicUrl())->assertOk()->assertDontSee('Private Owner')->assertDontSee('9877777777')->assertDontSee('Hidden Lane')->assertDontSee('rokerage');
        $doc = $p->documents()->first();
        $this->get("/admin/documents/{$doc->id}")->assertRedirect('/login');
        $this->actingAs($this->employee('accounts_executive'))->get("/admin/documents/{$doc->id}")->assertForbidden();
    }

    public function test_filters_saved_items_and_public_pages(): void
    {
        $a = $this->property(['title' => 'Cheap flat', 'price' => 2000000, 'amenities' => ['Lift']]);
        $this->property(['title' => 'Big villa', 'price' => 20000000, 'bhk' => 5]);
        $this->property(['title' => 'Hidden draft', 'is_published' => false, 'status' => 'draft']);
        $this->get('/properties?type=sale&max=3000000&bhk=2&amenities[]=Lift')->assertSee('Cheap flat')->assertDontSee('Big villa')->assertDontSee('Hidden draft');
        foreach (['/', '/about', '/services', '/contact', '/privacy', '/terms', '/properties?view=map', '/post-property', '/sitemap.xml', '/robots.txt', '/login'] as $url) {
            $this->get($url)->assertOk();
        }
        $cookie = $this->postJson("/saved/{$a->code}")->assertJson(['saved' => true])->getCookie('visitor')->getValue();
        $this->withCookie('visitor', $cookie)->get('/saved')->assertSee('Cheap flat');
        $this->withCookie('visitor', $cookie)->post('/searches', ['type' => 'sale', 'bhk' => 2]);
        $this->withCookie('visitor', $cookie)->get('/saved')->assertSee('2 BHK Properties for sale');
    }

    public function test_visit_booking_reaches_the_executive(): void
    {
        $sales = $this->employee('sales_executive');
        $p = $this->property();
        $form = ['name' => 'Visitor', 'phone' => '9888888888', 'property_id' => $p->id, 'date' => today()->addDays(2)->toDateString(), 'time' => '15:00', 'visit_type' => 'virtual', 'needs_pickup' => 1];
        $this->post('/visit', $form)->assertSessionHasErrors('pickup_address');
        $this->post('/visit', $form + ['pickup_address' => 'Station', 'needs_home_loan' => 1])->assertSessionHasNoErrors();
        $this->post('/visit', $form + ['pickup_address' => 'Station']);
        $v = SiteVisit::sole();
        $this->assertSame([$sales->id, 'virtual', true, true], [$v->assigned_to, $v->visit_type, (bool) $v->needs_pickup, (bool) $v->needs_home_loan]);
        $this->actingAs($sales)->get('/admin/site-visits?view=calendar&month='.$v->visit_at->format('Y-m'))->assertOk()->assertSee('Visitor');
        $this->get("/calendar/{$sales->refresh()->calendar_token}.ics")->assertOk()->assertSee('BEGIN:VEVENT');
    }

    public function test_bots_bad_phones_and_outside_leads(): void
    {
        $this->post('/enquire', ['name' => 'Bot', 'phone' => '9888888888', 'company_site' => 'x'])->assertSessionHasErrors();
        $this->post('/enquire', ['name' => 'Bad', 'phone' => '12345'])->assertSessionHasErrors('phone');
        $this->assertSame(0, Lead::count());
        app(Settings::class)->set(['webhook_token' => str_repeat('k', 40)]);
        $this->postJson('/hooks/leads/wrong', ['name' => 'Ad lead', 'phone' => '9899999999'])->assertNotFound();
        $this->postJson('/hooks/leads/'.str_repeat('k', 40), ['name' => 'Ad lead', 'phone' => '9899999999', 'source' => 'facebook'])->assertSuccessful();
        $this->assertSame('facebook', Lead::sole()->source);
    }

    public function test_script_in_an_enquiry_is_shown_as_text(): void
    {
        $this->post('/enquire', ['name' => '<script>alert(1)</script>', 'phone' => '9888888888', 'message' => '<img src=x onerror=alert(1)>']);
        $this->actingAs($this->admin())->get('/admin/leads/'.Lead::value('id'))->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('<img src=x', false);
    }

    public function test_follow_up_cycle(): void
    {
        $sales = $this->employee('sales_executive');
        $this->post('/enquire', ['name' => 'Someone', 'phone' => '9888888888']);
        $lead = Lead::sole();
        $this->actingAs($sales)->post('/admin/follow-ups', ['lead_id' => $lead->id, 'due_at' => now()->addHour()->format('Y-m-d H:i'), 'type' => 'call', 'remind_minutes' => 30, 'notes' => 'Ask budget'])->assertSessionHasNoErrors();
        $f = FollowUp::sole();
        $this->put("/admin/follow-ups/{$f->id}", ['action' => 'complete', 'outcome' => 'Budget 40 lakh', 'next_at' => now()->addDays(2)->format('Y-m-d H:i')])->assertSessionHasNoErrors();
        $this->assertSame(['completed', 2], [$f->refresh()->status, FollowUp::count()]);
    }
}
