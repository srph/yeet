<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Sign-in is Discord-only, which an agent or a script cannot complete. This
 * prints a session cookie for a local user instead, so the dashboard can be
 * opened without adding a login route.
 *
 * The Discord allowlist is only checked in the OAuth callback; /dashboard
 * itself is plain `auth`, so the user needs no entry in discord_admin_ids.
 */
#[Signature('dev:session {handle=dev : Created as a demo user when no user has this Discord handle}')]
#[Description('Print a session cookie that signs in a local user (local environment only)')]
class DevSession extends Command
{
    public function handle(Encrypter $encrypter): int
    {
        if (! app()->isLocal()) {
            $this->error('dev:session only runs when APP_ENV=local.');

            return self::FAILURE;
        }

        $handle = (string) $this->argument('handle');

        // An existing user is signed in as-is and never modified.
        $user = User::firstWhere('discord_handle', $handle) ?? $this->createDemoUser($handle);

        $session = session()->driver();
        $session->start();
        $session->put(Auth::guard('web')->getName(), $user->getAuthIdentifier());
        $session->save();

        // The envelope EncryptCookies expects, URL-encoded the way the
        // framework sends its own cookies.
        $name = (string) config('session.cookie');
        $value = $encrypter->encrypt(CookieValuePrefix::create($name, $encrypter->getKey()).$session->getId(), false);

        // Only the cookie goes to stdout, so `$(php artisan dev:session)` is
        // usable as a Cookie header.
        $this->line($name.'='.rawurlencode($value));

        return self::SUCCESS;
    }

    /**
     * Its Discord id isn't a number, so it can never be a real Discord
     * account's — and the OAuth callback can never sign in as it.
     */
    private function createDemoUser(string $handle): User
    {
        $user = User::create([
            'discord_id' => "dev:{$handle}",
            'discord_handle' => $handle,
            'name' => Str::headline($handle),
            'email' => "{$handle}@dev.invalid",
            'email_verified_at' => now(),
            // Discord is the only login path; the column still needs a value.
            'password' => Str::random(64),
        ]);

        $this->output->getErrorStyle()->writeln("Created demo user {$handle}.");

        return $user;
    }
}
