<?php

namespace App\Support;

use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;

/**
 * Removes personal and secret data from Sentry events before they leave the server
 * (config/sentry.php `before_send`). Only the user id is kept; request bodies,
 * cookies and auth headers are dropped or masked; tokens in URLs are masked.
 */
class SentryScrubber
{
    /** Request fields whose values are never sent (matched case-insensitively, as substrings). */
    private const SENSITIVE_KEYS = [
        'password', 'token', 'secret', 'code', 'otp', 'two_factor', 'recovery',
        'email', 'phone', 'address', 'name', 'birth', 'dob', 'guardian',
        'card', 'cvv', 'account', 'iban', 'swift', 'routing', 'bank', 'payout', 'bkash', 'tax',
        'cookie', 'authorization', 'session', 'xsrf', 'csrf', 'signature',
    ];

    /** Path segments after these words are tokens (guardian consent, opt-in confirmation …). */
    private const TOKEN_PATHS = '#/(guardian-consent|confirm|unsubscribe|verify|reset-password|email/verify)/[^/?\#]+#i';

    public static function beforeSend(Event $event, ?EventHint $hint = null): ?Event
    {
        $user = $event->getUser();
        $event->setUser($user && $user->getId() !== null ? UserDataBag::createFromUserIdentifier($user->getId()) : null);

        $request = $event->getRequest();

        if ($request !== []) {
            if (isset($request['url']) && is_string($request['url'])) {
                $request['url'] = self::scrubUrl($request['url']);
            }

            unset($request['cookies'], $request['data'], $request['env']);

            if (isset($request['query_string']) && is_string($request['query_string'])) {
                parse_str($request['query_string'], $query);
                $request['query_string'] = http_build_query(self::scrubArray($query));
            }

            if (isset($request['headers']) && is_array($request['headers'])) {
                $request['headers'] = self::scrubArray($request['headers']);
            }

            $event->setRequest($request);
        }

        $event->setExtra(self::scrubArray($event->getExtra()));

        return $event;
    }

    public static function scrubUrl(string $url): string
    {
        $url = (string) preg_replace(self::TOKEN_PATHS, '/$1/[Filtered]', $url);

        if (! str_contains($url, '?')) {
            return $url;
        }

        [$path, $query] = explode('?', $url, 2);
        parse_str($query, $params);

        return $path.'?'.http_build_query(self::scrubArray($params));
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function scrubArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $data[$key] = '[Filtered]';
            } elseif (is_array($value)) {
                $data[$key] = self::scrubArray($value);
            }
        }

        return $data;
    }

    private static function isSensitive(string $key): bool
    {
        $key = strtolower($key);

        foreach (self::SENSITIVE_KEYS as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }
}
