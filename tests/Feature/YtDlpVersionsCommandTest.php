<?php

use App\Jobs\CheckYtDlpVersions;
use App\Services\YtDlpVersions;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(function () {
    Process::fake(['*' => Process::result('2026.07.04')]);
    Http::fake(['api.github.com/*' => Http::response(['tag_name' => '2026.12.12'])]);
});

it('stores the check for the dashboard and reports it', function () {
    $this->artisan('ytdlp:versions')
        ->expectsOutputToContain('installed: 2026.07.04')
        ->expectsOutputToContain('latest:    2026.12.12')
        ->expectsOutputToContain('out of date')
        ->assertSuccessful();

    expect(Cache::get(YtDlpVersions::CACHE_KEY))->not->toBeNull();
});

it('runs the check from the Check now job', function () {
    (new CheckYtDlpVersions)->handle(app(YtDlpVersions::class));

    expect(app(YtDlpVersions::class)->snapshot())->latest->toBe('2026.12.12');
});

it('is scheduled daily', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains($event->command ?? '', 'ytdlp:versions'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 4 * * *');
});
