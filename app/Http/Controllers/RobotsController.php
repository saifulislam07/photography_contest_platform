<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Dynamic robots.txt: everything is blocked unless APP_ENV is production.
 */
class RobotsController extends Controller
{
    public function __invoke(): Response
    {
        $lines = app()->isProduction()
            ? [
                'User-agent: *',
                'Disallow: /admin',
                'Disallow: /judge',
                'Disallow: /user',
                'Disallow: /email',
                'Disallow: /two-factor-challenge',
                'Disallow: /reset-password',
                'Allow: /',
                '',
                'Sitemap: '.url('sitemap.xml'),
            ]
            : [
                'User-agent: *',
                'Disallow: /',
            ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
