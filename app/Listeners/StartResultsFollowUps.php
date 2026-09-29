<?php

namespace App\Listeners;

use App\Events\ResultsPublished;
use App\Jobs\IssueCertificates;
use App\Jobs\SendResultEmails;

/**
 * After publishing: personal results emails (mail queue, throttled) and the
 * certificates (generated in the background).
 */
class StartResultsFollowUps
{
    public function handle(ResultsPublished $event): void
    {
        SendResultEmails::dispatch($event->edition);
        IssueCertificates::dispatch($event->edition);
    }
}
