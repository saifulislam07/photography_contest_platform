<?php

use App\Support\SentryScrubber;
use Sentry\Event;
use Sentry\UserDataBag;

it('keeps only the user id', function () {
    $event = Event::createEvent();
    $user = UserDataBag::createFromUserIdentifier(42);
    $user->setEmail('entrant@example.com');
    $user->setIpAddress('203.0.113.7');
    $event->setUser($user);

    $scrubbed = SentryScrubber::beforeSend($event);

    expect($scrubbed->getUser()->getId())->toBe(42)
        ->and($scrubbed->getUser()->getEmail())->toBeNull()
        ->and($scrubbed->getUser()->getIpAddress())->toBeNull();
});

it('drops request bodies and cookies and masks secrets in headers and query strings', function () {
    $event = Event::createEvent();
    $event->setRequest([
        'url' => 'https://awards.test/guardian-consent/abcdef123456?signature=xyz&page=2',
        'method' => 'POST',
        'query_string' => 'token=secret&page=2',
        'data' => ['password' => 'hunter2', 'payout_account' => '0123456789'],
        'cookies' => ['photography-contest-session' => 'abc'],
        'headers' => ['authorization' => ['Bearer x'], 'x-xsrf-token' => ['y'], 'accept' => ['text/html']],
    ]);
    $event->setExtra(['email' => 'a@b.c', 'order' => ['card_number' => '4111', 'total' => 100]]);

    $request = SentryScrubber::beforeSend($event)->getRequest();

    expect($request)->not->toHaveKeys(['data', 'cookies'])
        ->and($request['url'])->toBe('https://awards.test/guardian-consent/[Filtered]?signature=%5BFiltered%5D&page=2')
        ->and($request['query_string'])->toBe('token=%5BFiltered%5D&page=2')
        ->and($request['headers']['authorization'])->toBe('[Filtered]')
        ->and($request['headers']['x-xsrf-token'])->toBe('[Filtered]')
        ->and($request['headers']['accept'])->toBe(['text/html'])
        ->and($event->getExtra())->toBe(['email' => '[Filtered]', 'order' => ['card_number' => '[Filtered]', 'total' => 100]]);
});
