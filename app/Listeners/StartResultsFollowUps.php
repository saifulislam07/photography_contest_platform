<?php

namespace App\Listeners;

use App\Events\ResultsPublished;
use App\Jobs\BuildShowcase;
use App\Jobs\IssueCertificates;
use App\Jobs\SendResultEmails;

/**
 * After publishing: personal results emails (mail queue, throttled), the
 * certificates and the winners gallery images (generated in the background).
 */
class StartResultsFollowUps
{
    public function handle(ResultsPublished $event): void
    {
        SendResultEmails::dispatch($event->edition);
        IssueCertificates::dispatch($event->edition);
        BuildShowcase::dispatch($event->edition);
    }
}
