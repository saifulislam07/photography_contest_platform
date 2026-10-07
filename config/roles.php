<?php

/*
| Permission matrix, seeded by RolesAndPermissionsSeeder.
|
| `permissions` lists the actions per area; each becomes "{area}.{action}".
| `roles` maps a role to permission patterns; "area.*" expands to every action
| of that area. super-admin additionally bypasses every gate (Gate::before).
*/

return [

    'permissions' => [
        'editions' => ['view', 'create', 'update', 'delete', 'activate', 'force-phase'],
        'categories' => ['view', 'create', 'update', 'delete'],
        'entries' => ['view', 'update', 'moderate', 'export'],
        'orders' => ['view', 'verify', 'export'],
        'refunds' => ['view', 'issue'],
        'coupons' => ['view', 'create', 'update', 'delete'],
        'judging' => ['view', 'manage', 'score'],
        'results' => ['view', 'manage', 'publish'],
        'payouts' => ['view', 'manage'],
        'sponsors' => ['view', 'create', 'update', 'delete', 'view-own-report'],
        'cms' => ['view', 'create', 'update', 'delete'],
        'users' => ['view', 'update', 'block', 'impersonate', 'assign-roles'],
        'reports' => ['view', 'export'],
        'emails' => ['view', 'update'],
        'activity' => ['view'],
        'privacy' => ['view', 'manage'],
        'settings' => ['view', 'update'],
        // Kill switches (Phase 20): pause payment methods, site-wide banner.
        'operations' => ['view', 'payments', 'banner'],
        // Press kit and journalists' access requests (Phase 21).
        'press' => ['view', 'manage'],
        // People's Choice public votes: set up, open/close, review and void votes (Phase 22).
        // Giving the prize also needs results.manage.
        'voting' => ['view', 'manage'],
        // Newsletter campaigns, referrals and ambassadors (Phase 24).
        'marketing' => ['view', 'manage'],
    ],

    'roles' => [
        'super-admin' => ['*'],

        'contest-manager' => [
            'editions.*', 'categories.*', 'entries.*', 'coupons.*', 'judging.view', 'judging.manage',
            'results.*', 'payouts.view', 'sponsors.view', 'sponsors.create', 'sponsors.update', 'sponsors.delete',
            'cms.*', 'emails.*', 'users.view', 'reports.view', 'settings.view', 'activity.view',
            'operations.*', 'press.*', 'voting.*', 'marketing.*',
        ],

        'finance' => [
            'orders.*', 'refunds.*', 'coupons.*', 'reports.*', 'entries.view', 'users.view', 'payouts.*',
            'operations.view', 'operations.payments',
        ],

        'support' => [
            'users.view', 'users.update', 'users.block', 'users.impersonate',
            'entries.view', 'orders.view', 'cms.view', 'emails.view', 'privacy.view', 'privacy.manage',
            'operations.view', 'operations.banner', 'press.view', 'press.manage', 'voting.view',
        ],

        'judge' => ['judging.score'],

        'sponsor-viewer' => ['sponsors.view-own-report'],

        'photographer' => [],

        // Ambassadors use the photographer panel plus their own dashboard; no admin access.
        'ambassador' => [],
    ],

];
