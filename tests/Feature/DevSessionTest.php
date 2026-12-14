<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

function runningLocally(): void
{
    app()->detectEnvironment(fn (): string => 'local');
    // phpunit.xml uses the array driver, which a later request can't read.
    config(['session.driver' => 'database']);
}

/** @return array{string, string} */
function printedCookie(?string $handle = null): array
{
    expect(Artisan::call('dev:session', array_filter(['handle' => $handle])))->toBe(0);

    // A buffered test output has no stderr, so the "created" notice precedes
    // the cookie line here.
    $lines = explode("\n", trim(Artisan::output()));
    [$name, $value] = explode('=', (string) end($lines), 2);

    // The session must come back from the database, not from the store the
    // command just used.
    app()->forgetInstance('session');
    app()->forgetInstance('session.store');
    Auth::forgetGuards();

    return [$name, rawurldecode($value)];
}

it('refuses to run outside the local environment', function () {
    $this->artisan('dev:session')->assertFailed();

    expect(User::count())->toBe(0)
        ->and(DB::table('sessions')->count())->toBe(0);
});

it('prints a cookie that opens the dashboard as a new demo user', function () {
    runningLocally();

    [$name, $value] = printedCookie();

    $user = User::sole();
    expect($user->discord_handle)->toBe('dev')
        ->and($user->discord_id)->toBe('dev:dev');

    // Deferred props are never loaded, so the dashboard's yt-dlp lookups
    // don't run.
    config(['inertia.testing.ensure_pages_exist' => false]);
    $this->withUnencryptedCookie($name, $value)
        ->get('/dashboard')
        ->assertOk();
});

it('reuses the demo user on a second run', function () {
    runningLocally();

    printedCookie();
    printedCookie();

    expect(User::count())->toBe(1)
        ->and(DB::table('sessions')->count())->toBe(2);
});

it('signs in an existing user without changing them', function () {
    runningLocally();
    $user = User::factory()->create(['discord_id' => '123', 'discord_handle' => 'kier', 'name' => 'Real Admin']);

    [$name, $value] = printedCookie('kier');

    expect(User::count())->toBe(1)
        ->and($user->refresh()->name)->toBe('Real Admin');

    $this->withUnencryptedCookie($name, $value)
        ->get('/login')
        ->assertRedirect('/dashboard');
});
