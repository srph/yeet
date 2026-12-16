<?php

namespace App\Jobs;

use App\Services\YtDlpVersions;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The dashboard's Check now. Queued so the web request never waits on
 * GitHub, and on its own queue so it never waits behind downloads.
 */
class CheckYtDlpVersions implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Pressing the button repeatedly queues one check. */
    public int $uniqueFor = 300;

    public function __construct()
    {
        $this->onQueue('maintenance');
    }

    public function handle(YtDlpVersions $versions): void
    {
        $versions->refresh();
    }
}
