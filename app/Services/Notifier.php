<?php

namespace App\Services;

use App\Jobs\SendMail;
use App\Models\User;
use App\Notifications\Alert;

class Notifier
{
    /** @param iterable<User|null>|User|null $users */
    public static function send(iterable|User|null $users, string $icon, string $title, string $body, string $url): void
    {
        $users = collect($users instanceof User ? [$users] : $users)->filter()->unique('id')->where('is_active', true);
        foreach ($users as $user) {
            if ($user->id === auth()->id()) {
                continue; // nobody needs an alert about their own action
            }
            $user->notify(new Alert($icon, $title, $body, $url));
            if (SendMail::enabled()) {
                SendMail::dispatch($user->email, $title, $body, $url)->afterCommit();
            }
        }
    }

    public static function toHolders(string $permission, string $icon, string $title, string $body, string $url, ?User $also = null): void
    {
        self::send(User::withPermission($permission)->push($also), $icon, $title, $body, $url);
    }
}
