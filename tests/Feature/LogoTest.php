<?php

namespace Tests\Feature;

use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LogoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_standard_logo_is_used_until_another_is_uploaded(): void
    {
        $this->get('/')->assertSee('brand/logo.webp')->assertSee('favicon.ico')->assertSee('brand/share.jpg');
        $this->get('/login')->assertSee('brand/logo.webp');
        $this->assertStringStartsWith('data:image/jpeg', logo_data());

        Storage::fake('public_files');
        Storage::disk('public_files')->put('company/x.png', file_get_contents(public_path('brand/icon.png')));
        app(Settings::class)->set(['company_logo' => 'company/x.png']);
        $this->get('/')->assertSee('company/x.png')->assertDontSee('brand/logo.webp');
        $this->assertStringStartsWith('data:image/png', logo_data());
    }

    public function test_emails_carry_the_logo(): void
    {
        config(['mail.default' => 'array']);
        Mail::send('emails.alert', ['subject' => 'Hi', 'body' => 'Text', 'url' => null], fn ($m) => $m->to('a@example.com')->from('b@example.com')->subject('Hi'));
        $sent = app('mailer')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $this->assertStringContainsString('cid:', $sent->getHtmlBody());
        $this->assertCount(1, $sent->getAttachments());
    }
}
