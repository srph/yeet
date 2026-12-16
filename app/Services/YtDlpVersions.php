<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Installed vs. latest yt-dlp, for the dashboard.
 *
 * An out-of-date yt-dlp doesn't fail loudly: when YouTube ships a player
 * change, the old challenge solver crashes, every real stream is dropped, and
 * probe() just sees storyboards — "No downloadable stream is available". The
 * only tell is the version number, so it goes where someone will see it.
 *
 * Two paths. refresh() does the slow work (shells out, calls GitHub) and is
 * only run by the scheduler, `ytdlp:versions` and the Check now job.
 * snapshot() is what the dashboard calls: a cache read and a stat, so a page
 * load never waits on GitHub.
 */
class YtDlpVersions
{
    public const CACHE_KEY = 'ytdlp.versions';

    private const RELEASES_API = 'https://api.github.com/repos/yt-dlp/yt-dlp/releases/latest';

    public function __construct(private readonly string $binary) {}

    /**
     * The last check, or null if there hasn't been one.
     *
     * `yt-dlp -U` rewrites the binary, so a new mtime means a new version:
     * re-read --version once so an update shows on the next load, without
     * touching GitHub.
     *
     * @return array<string, mixed>|null
     */
    public function snapshot(): ?array
    {
        $stored = Cache::get(self::CACHE_KEY);

        if (! is_array($stored)) {
            return null;
        }

        $mtime = $this->binaryMtime();

        if ($mtime !== ($stored['binary_mtime'] ?? null)) {
            $stored = $this->store([
                ...$stored,
                'current' => $this->readInstalled(),
                'binary_mtime' => $mtime,
            ]);
        }

        return $this->present($stored);
    }

    /**
     * Check both versions now and store the result. The only caller of
     * GitHub. If the lookup fails, the last good release is kept — a flaky
     * request shouldn't hide that the install is behind.
     *
     * @return array<string, mixed>
     */
    public function refresh(): array
    {
        $previous = Cache::get(self::CACHE_KEY);
        $release = $this->fetchLatest();

        return $this->present($this->store([
            'current' => $this->readInstalled(),
            'binary_mtime' => $this->binaryMtime(),
            'release' => $release ?? (is_array($previous) ? ($previous['release'] ?? null) : null),
            'latest_error' => $release ? null : 'GitHub lookup failed',
            'checked_at' => now()->toIso8601String(),
        ]));
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    private function store(array $stored): array
    {
        Cache::forever(self::CACHE_KEY, $stored);

        return $stored;
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array{
     *   current: string|null,
     *   latest: string|null,
     *   latest_url: string|null,
     *   latest_released_at: string|null,
     *   latest_error: string|null,
     *   outdated: bool,
     *   checked_at: string|null,
     *   binary: string,
     *   hostname: string,
     *   app_path: string,
     * }
     */
    private function present(array $stored): array
    {
        $current = $stored['current'] ?? null;
        $release = $stored['release'] ?? null;
        $latest = $release['version'] ?? null;

        return [
            'current' => $current,
            'latest' => $latest,
            'latest_url' => $release['url'] ?? null,
            'latest_released_at' => $release['released_at'] ?? null,
            'latest_error' => $stored['latest_error'] ?? null,
            // Date versions (2026.12.12, nightlies add a .HHMMSS part) compare
            // correctly as dotted numbers. A nightly ahead of stable is fine.
            'outdated' => $current !== null
                && $latest !== null
                && version_compare($current, $latest, '<'),
            'checked_at' => $stored['checked_at'] ?? null,
            // The rest is for the update prompt, so an agent knows where to go.
            'binary' => $this->binary,
            'hostname' => gethostname() ?: 'unknown',
            'app_path' => $this->appPath(),
        ];
    }

    private function readInstalled(): ?string
    {
        try {
            $result = Process::timeout(15)->run([$this->binary, '--version']);
        } catch (Throwable) {
            return null;
        }

        $version = trim($result->output());

        return $result->successful() && $version !== '' ? $version : null;
    }

    /**
     * Runs off the request path, so it can afford a longer timeout and a
     * retry. GitHub's unauthenticated limit is 60/hour per IP; a daily check
     * plus the odd button press is nowhere near it.
     *
     * @return array{version: string, url: string|null, released_at: string|null}|null
     */
    private function fetchLatest(): ?array
    {
        try {
            $response = Http::timeout(10)
                ->retry(2, 1000, throw: false)
                ->acceptJson()
                ->withUserAgent('yeet-dashboard')
                ->get(self::RELEASES_API);
        } catch (Throwable) {
            return null;
        }

        $tag = $response->json('tag_name');

        if (! $response->successful() || ! is_string($tag) || $tag === '') {
            return null;
        }

        return [
            'version' => $tag,
            'url' => $response->json('html_url'),
            'released_at' => $response->json('published_at'),
        ];
    }

    private function binaryMtime(): ?int
    {
        $path = $this->resolveBinary();

        if ($path === null) {
            return null;
        }

        clearstatcache(true, $path);

        return filemtime($path) ?: null;
    }

    /** YTDLP_BINARY may be a bare name resolved through PATH. */
    private function resolveBinary(): ?string
    {
        if (str_contains($this->binary, '/')) {
            return is_file($this->binary) ? $this->binary : null;
        }

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $candidate = rtrim($dir, '/').'/'.$this->binary;

            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Forge zero-downtime deploys run from releases/<id>, which PHP sees with
     * the symlink resolved — but that release is gone a deploy later. Point at
     * the `current` symlink instead when that's the layout.
     */
    private function appPath(): string
    {
        $base = base_path();
        $parent = dirname($base);

        if (basename($parent) === 'releases' && is_dir(dirname($parent).'/current')) {
            return dirname($parent).'/current';
        }

        return $base;
    }
}
