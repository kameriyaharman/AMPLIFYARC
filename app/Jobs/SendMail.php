<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public string $to, public string $subject, public string $body, public ?string $url = null) {}

    public function handle(): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => ['transport' => 'smtp', 'host' => setting('mail_host'), 'port' => (int) setting('mail_port'), 'username' => setting('mail_username') ?: null, 'password' => setting('mail_password') ?: null, 'timeout' => 15],
        ]);
        Mail::purge('smtp');
        Mail::send('emails.alert', ['subject' => $this->subject, 'body' => $this->body, 'url' => $this->url], fn ($m) => $m
            ->to($this->to)->subject($this->subject)->from(setting('mail_from') ?: setting('mail_username'), setting('company_name')));
    }

    public static function enabled(): bool
    {
        return setting('email_notifications') && setting('mail_host');
    }
}
