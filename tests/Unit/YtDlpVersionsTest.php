<?php

use App\Services\YtDlpVersions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(fn () => Cache::flush());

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

    expect((new YtDlpVersions('yt-dlp'))())
        ->current->toBe('2026.07.04')
        ->latest->toBe('2026.12.12')
        ->latest_url->toBe('https://github.com/yt-dlp/yt-dlp/releases/tag/2026.12.12')
        ->outdated->toBeTrue();
});

it('is up to date on the latest release or a newer nightly', function (string $installed) {
    Process::fake(['*' => Process::result($installed)]);
    fakeLatestRelease();

    expect((new YtDlpVersions('yt-dlp'))()['outdated'])->toBeFalse();
})->with(['2026.12.12', '2026.12.14.232457']);

it('reports unknown rather than outdated when the binary fails', function () {
    Process::fake(['*' => Process::result(errorOutput: 'not found', exitCode: 127)]);
    fakeLatestRelease();

    expect((new YtDlpVersions('yt-dlp'))())
        ->current->toBeNull()
        ->outdated->toBeFalse();
});

it('caches a failed lookup so GitHub being down is one timeout, not one per load', function () {
    Process::fake(['*' => Process::result('2026.07.04')]);

    $calls = 0;
    Http::fake(function () use (&$calls) {
        $calls++;

        throw new ConnectionException('down');
    });

    $versions = new YtDlpVersions('yt-dlp');

    expect($versions()['latest'])->toBeNull();
    $versions();

    expect($calls)->toBe(1);
});
