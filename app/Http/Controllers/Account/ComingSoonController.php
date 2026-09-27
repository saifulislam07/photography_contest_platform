<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Placeholder for user panel sections built in later phases.
 */
class ComingSoonController extends Controller
{
    /** section => [title, phase that builds it] */
    public const SECTIONS = [
        'entries' => ['My Entries', 9],
        'cart' => ['Cart', 9],
        'payments' => ['Payments', 11],
        'results' => ['Results', 18],
        'certificates' => ['Certificates', 18],
    ];

    public function __invoke(string $section): Response
    {
        abort_unless(isset(self::SECTIONS[$section]), 404);

        [$title] = self::SECTIONS[$section];

        seo()->title(__($title))->noindex();

        return Inertia::render('User/ComingSoon', ['section' => $section, 'title' => __($title)]);
    }
}
