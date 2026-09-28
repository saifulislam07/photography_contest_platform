<?php

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Assert;

/*
 * Blind judging contract (Phase 16): whatever a judge endpoint returns — JSON or
 * Inertia page props — must not reveal who made an entry or where it came from.
 *
 *   assertBlind($response, [$entrant->name, $entrant->email, $upload->original_name]);
 *
 * Checks every key at any depth against BLIND_FORBIDDEN_KEYS and the whole
 * serialised payload against the given PII strings and forbidden fragments.
 * The shared `auth` prop (the judge's own account) and `impersonation` are
 * excluded from the key check only.
 */

const BLIND_FORBIDDEN_KEYS = [
    'user', 'user_id', 'userId', 'email', 'country', 'city', 'phone', 'date_of_birth',
    'original_name', 'originalName', 'filename', 'file_name', 'path', 'disk', 'sha256',
    'exif', 'meta', 'camera_make', 'camera_model', 'lens', 'gps_present', 'taken_at', 'location',
    'upload_id', 'uploadId', 'upload', 'order', 'order_id', 'orders', 'payment', 'payments', 'invoice',
    'entry_id', 'entryId', 'submitted_at', 'created_at',
];

/** Substrings that would betray storage layout or identity. */
const BLIND_FORBIDDEN_FRAGMENTS = ['originals/', 'X-Amz-Credential=originals'];

/**
 * @param  list<string>  $pii  strings that must not appear anywhere (entrant name, email, file names…)
 */
function assertBlind(TestResponse $response, array $pii = []): void
{
    $payload = $response->headers->get('Content-Type') === 'application/json' || str_starts_with((string) $response->headers->get('Content-Type'), 'application/json')
        ? $response->json()
        : ($response->viewData('page')['props'] ?? null);

    Assert::assertIsArray($payload, 'The judge endpoint returned no inspectable payload.');

    blindWalk($payload, '');

    $serialised = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    foreach ([...array_filter($pii, fn ($value) => is_string($value) && mb_strlen($value) >= 3), ...BLIND_FORBIDDEN_FRAGMENTS] as $needle) {
        Assert::assertStringNotContainsString($needle, $serialised, "Blind contract: \"{$needle}\" leaked into a judge response.");
    }
}

/**
 * @param  array<mixed>  $data
 */
function blindWalk(array $data, string $trail): void
{
    foreach ($data as $key => $value) {
        $path = $trail === '' ? (string) $key : "{$trail}.{$key}";

        if ($trail === '' && in_array($key, ['auth', 'impersonation'], true)) {
            continue;
        }

        if (is_string($key)) {
            Assert::assertNotContains($key, BLIND_FORBIDDEN_KEYS, "Blind contract: forbidden key \"{$path}\" in a judge response.");
        }

        if (is_array($value)) {
            blindWalk($value, $path);
        }
    }
}
