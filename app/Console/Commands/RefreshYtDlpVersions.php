<?php

namespace App\Console\Commands;

use App\Services\YtDlpVersions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Checks installed vs. latest yt-dlp and stores it for the dashboard, which
 * only ever reads the result. The scheduler runs it daily; run it by hand
 * right after `yt-dlp -U` so the card flips without waiting a day.
 */
#[Signature('ytdlp:versions')]
#[Description('Check installed vs. latest yt-dlp and store the result for the dashboard')]
class RefreshYtDlpVersions extends Command
{
    public function handle(YtDlpVersions $versions): int
    {
        $v = $versions->refresh();

        $this->line('installed: '.($v['current'] ?? 'unknown'));
        $this->line('latest:    '.($v['latest'] ?? 'unknown'));

        if ($v['latest_error']) {
            $this->warn($v['latest_error'].' — kept the last known release.');
        }

        if ($v['outdated']) {
            $this->error('yt-dlp is out of date.');
        } elseif ($v['current'] !== null && $v['latest'] !== null) {
            $this->info('yt-dlp is up to date.');
        }

        return $v['current'] !== null ? self::SUCCESS : self::FAILURE;
    }
}
