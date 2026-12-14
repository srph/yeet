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
 */
class YtDlpVersions
{
    private const RELEASES_API = 'https://api.github.com/repos/yt-dlp/yt-dlp/releases/latest';

    public function __construct(private readonly string $binary) {}

    /**
     * @return array{
     *   current: string|null,
     *   latest: string|null,
     *   latest_url: string|null,
     *   latest_released_at: string|null,
     *   outdated: bool,
     *   binary: string,
     *   hostname: string,
     *   app_path: string,
     * }
     */
    public function __invoke(): array
    {
        $current = $this->current();
        $latest = $this->latest();

        return [
            'current' => $current,
            'latest' => $latest['version'] ?? null,
            'latest_url' => $latest['url'] ?? null,
            'latest_released_at' => $latest['released_at'] ?? null,
            // Date versions (2026.12.12, nightlies add a .HHMMSS part) compare
            // correctly as dotted numbers. A nightly ahead of stable is fine.
            'outdated' => $current !== null
                && isset($latest['version'])
                && version_compare($current, $latest['version'], '<'),
            // The rest is for the update prompt, so an agent knows where to go.
            'binary' => $this->binary,
            'hostname' => gethostname() ?: 'unknown',
            'app_path' => $this->appPath(),
        ];
    }

    /**
     * Keyed on the binary's mtime, so an update shows up on the next page
     * load without waiting out a TTL — `yt-dlp -U` rewrites the file.
     */
    private function current(): ?string
    {
        $path = $this->resolveBinary();
        $mtime = $path ? (filemtime($path) ?: 0) : 0;

        return Cache::remember(
            'ytdlp.version.current:'.md5($this->binary.':'.$mtime),
            now()->addDay(),
            function (): ?string {
                try {
                    $result = Process::timeout(15)->run([$this->binary, '--version']);
                } catch (Throwable) {
                    return null;
                }

                $version = trim($result->output());

                return $result->successful() && $version !== '' ? $version : null;
            },
        );
    }

    /**
     * GitHub's unauthenticated limit is 60/hour per IP; six hours of cache
     * keeps this nowhere near it. A failed lookup is cached for a short while
     * too, so a GitHub outage doesn't put a 5s timeout on every page load.
     *
     * @return array{version: string, url: string|null, released_at: string|null}|null
     */
    private function latest(): ?array
    {
        $cached = Cache::get('ytdlp.version.latest');

        if (is_array($cached)) {
            return $cached['release'];
        }

        $release = $this->fetchLatest();

        Cache::put(
            'ytdlp.version.latest',
            ['release' => $release],
            $release ? now()->addHours(6) : now()->addMinutes(15),
        );

        return $release;
    }

    /** @return array{version: string, url: string|null, released_at: string|null}|null */
    private function fetchLatest(): ?array
    {
        try {
            $response = Http::timeout(5)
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
