<?php

/*
| Marketing tools (Phase 24). Percentages and validity are in Admin → Marketing →
| Referrals (App\Settings\MarketingSettings); these are the fixed rules.
*/

return [

    // Days a referral or ambassador link is remembered in the visitor's browser.
    'referral_cookie_days' => 30,

    /*
    | Public mailbox providers: two accounts on these domains are not "the same domain"
    | for the self-referral check (App\Services\Marketing\SelfReferralCheck).
    */
    'public_email_domains' => [
        'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'yahoo.co.in', 'ymail.com', 'outlook.com', 'hotmail.com',
        'hotmail.co.uk', 'live.com', 'msn.com', 'icloud.com', 'me.com', 'mac.com', 'aol.com', 'proton.me', 'protonmail.com',
        'gmx.de', 'gmx.net', 'gmx.com', 'web.de', 'mail.ru', 'yandex.ru', 'yandex.com', 'qq.com', '163.com', 'zoho.com',
        'rediffmail.com', 'fastmail.com', 'tutanota.com', 'hey.com',
    ],

];
