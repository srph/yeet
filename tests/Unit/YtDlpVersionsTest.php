<?php

use App\Services\YtDlpVersions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Cache::flush();
    Sleep::fake(); // Http retry backoff
});

function fakeLatestRelease(string $tag = '2026.12.12'): void
{
    Http::fake([
        'api.github.com/*' => Http::response([
            'tag_name' => $tag,
            'html_url' => "https://github.com/yt-dlp/yt-dlp/releases/tag/{$tag}",
            'published_at' => '2026-12-12T00:00:00Z',
        ]),
    ]);
}

it('flags an installed version older than the latest release', function () {
    Process::fake(['*' => Process::result("2026.07.04\n")]);
    fakeLatestRelease();

    expect((new YtDlpVersions('yt-dlp'))->refresh())
        ->current->toBe('2026.07.04')
        ->latest->toBe('2026.12.12')
        ->latest_url->toBe('https://github.com/yt-dlp/yt-dlp/releases/tag/2026.12.12')
        ->latest_error->toBeNull()
        ->checked_at->not->toBeNull()
        ->outdated->toBeTrue();
});

it('is up to date on the latest release or a newer nightly', function (string $installed) {
    Process::fake(['*' => Process::result($installed)]);
    fakeLatestRelease();

    expect((new YtDlpVersions('yt-dlp'))->refresh()['outdated'])->toBeFalse();
})->with(['2026.12.12', '2026.12.14.232457']);

it('reports unknown rather than outdated when the binary fails', function () {
    Process::fake(['*' => Process::result(errorOutput: 'not found', exitCode: 127)]);
    fakeLatestRelease();

    expect((new YtDlpVersions('yt-dlp'))->refresh())
        ->current->toBeNull()
        ->outdated->toBeFalse();
});

it('returns null before the first check', function () {
    Http::preventStrayRequests();
    Process::fake();

    expect((new YtDlpVersions('yt-dlp'))->snapshot())->toBeNull();

    Process::assertNothingRan();
});

it('serves the stored check without calling GitHub', function () {
    Process::fake(['*' => Process::result('2026.07.04')]);
    fakeLatestRelease();
    $versions = new YtDlpVersions('yt-dlp');
    $versions->refresh();

    Http::fake(fn () => throw new RuntimeException('the dashboard path must not call GitHub'));

    expect($versions->snapshot())
        ->current->toBe('2026.07.04')
        ->latest->toBe('2026.12.12')
        ->outdated->toBeTrue();
});

it('keeps the last good release when GitHub is down', function () {
    Process::fake(['*' => Process::result('2026.07.04')]);
    fakeLatestRelease();
    $versions = new YtDlpVersions('yt-dlp');
    $versions->refresh();

    Http::fake(fn () => throw new ConnectionException('down'));

    expect($versions->refresh())
        ->latest->toBe('2026.12.12')
        ->latest_error->toBe('GitHub lookup failed')
        ->outdated->toBeTrue();
});

it('re-reads the installed version when the binary changes, without GitHub', function () {
    $binary = tempnam(sys_get_temp_dir(), 'yt-dlp');
    touch($binary, time() - 60);

    Process::fake(['*' => Process::sequence()
        ->push(Process::result('2026.07.04'))
        ->push(Process::result('2026.12.12')),
    ]);
    fakeLatestRelease();
    $versions = new YtDlpVersions($binary);
    $versions->refresh();

    // `yt-dlp -U` rewrites the file.
    touch($binary, time());
    Http::fake(fn () => throw new RuntimeException('the dashboard path must not call GitHub'));

    expect($versions->snapshot())
        ->current->toBe('2026.12.12')
        ->outdated->toBeFalse();

    // Stored, so the next load doesn't shell out again.
    $versions->snapshot();
    Process::assertRanTimes(fn ($process) => $process->command[1] === '--version', 2);

    unlink($binary);
});
