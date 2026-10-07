<?php

/*
| People's Choice public voting (Phase 22). See docs/voting.md.
*/

return [

    /*
    | Secret for the salted voter hashes (email, IP, network, user agent). Falls back
    | to APP_KEY. Changing it makes earlier voters unrecognisable, so set it once.
    */
    'hash_key' => env('VOTING_HASH_KEY') ?: env('APP_KEY'),

    // Hours the emailed confirmation link works.
    'token_hours' => 24,

    // Requests to vote per visitor IP (on top of Turnstile).
    'rate_limits' => [
        'per_minute' => 5,
        'per_hour' => 40,
        // Confirmation emails per address and hour, so the form cannot be used to flood a mailbox.
        'emails_per_hour' => 4,
    ],

    /*
    | When confirmed votes are flagged for review (App\Services\Voting\VoteScanner).
    | A flag never removes a vote; staff void flagged votes with a reason.
    */
    'flags' => [
        'same_ip' => 5,           // confirmed votes cast or confirmed from one IP address
        'same_subnet' => 15,      // … from one /24 (IPv4) or /48 (IPv6) network
        'burst_votes' => 10,      // votes for one entry …
        'burst_minutes' => 10,    // … confirmed within this many minutes
        'same_user_agent' => 8,   // votes for one entry from one browser signature …
        'same_user_agent_share' => 0.5, // … that are also at least this share of the entry's votes
    ],

    // Months after a round closes before its individual votes are deleted (the counts stay).
    'retention_months' => 12,

    /*
    | Throwaway-mailbox domains that cannot vote. Subdomains are blocked too
    | (x.mailinator.com). Keep this list maintained; add new services as they appear.
    */
    'disposable_domains' => [
        '0-mail.com', '10minutemail.com', '10minutemail.net', '10minutemail.co.uk', '20minutemail.com', '33mail.com',
        'anonbox.net', 'anonymbox.com', 'binkmail.com', 'bobmail.info', 'burnermail.io', 'byom.de',
        'chacuo.net', 'clrmail.com', 'cool.fr.nf', 'courriel.fr.nf', 'crazymailing.com', 'cuvox.de',
        'dayrep.com', 'deadaddress.com', 'discard.email', 'discardmail.com', 'discardmail.de', 'dispostable.com',
        'dodgit.com', 'dropmail.me', 'dudmail.com', 'einrot.com', 'email-fake.com', 'emailfake.com',
        'emailondeck.com', 'emailsensei.com', 'emailtemporanea.net', 'emltmp.com', 'fakeinbox.com', 'fakemail.net',
        'fakemailgenerator.com', 'fastacura.com', 'filzmail.com', 'fleckens.hu', 'getairmail.com', 'getnada.com',
        'gishpuppy.com', 'grr.la', 'guerrillamail.biz', 'guerrillamail.com', 'guerrillamail.de', 'guerrillamail.info',
        'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com', 'gustr.com', 'harakirimail.com', 'hmamail.com',
        'incognitomail.org', 'inboxbear.com', 'inboxkitten.com', 'jetable.org', 'jourrapide.com', 'kasmail.com',
        'killmail.com', 'kurzepost.de', 'letthemeatspam.com', 'lroid.com', 'mail-temp.com', 'mail.tm',
        'mail7.io', 'mailcatch.com', 'maildrop.cc', 'mailexpire.com', 'mailforspam.com', 'mailinator.com',
        'mailinator.net', 'mailinator2.com', 'mailmetrash.com', 'mailnesia.com', 'mailnull.com', 'mailpoof.com',
        'mailsac.com', 'mailtemp.info', 'mailtothis.com', 'meltmail.com', 'mintemail.com', 'mohmal.com',
        'moakt.com', 'mt2015.com', 'mvrht.com', 'my10minutemail.com', 'mytemp.email', 'mytrashmail.com',
        'nada.email', 'netmails.net', 'nowmymail.com', 'nwytg.net', 'objectmail.com', 'oneoffemail.com',
        'onetimeusemail.com', 'pokemail.net', 'proxymail.eu', 'rcpt.at', 'rhyta.com', 'rppkn.com',
        'sharklasers.com', 'shitmail.me', 'sogetthis.com', 'spam4.me', 'spambox.us', 'spamdecoy.net',
        'spamex.com', 'spamfree24.org', 'spamgourmet.com', 'spamherelots.com', 'spamhole.com', 'spaml.com',
        'spammotel.com', 'spamspot.com', 'superrito.com', 'teleworm.us', 'temp-mail.io', 'temp-mail.org',
        'tempail.com', 'tempemail.net', 'tempinbox.com', 'tempmail.com', 'tempmail.de', 'tempmail.dev',
        'tempmail.net', 'tempmail.plus', 'tempmailo.com', 'tempmailaddress.com', 'tempr.email', 'temporaryemail.net',
        'temporaryinbox.com', 'thankyou2010.com', 'throwam.com', 'throwawaymail.com', 'tmail.ws', 'tmailinator.com',
        'tmpmail.net', 'tmpmail.org', 'trash-mail.com', 'trashmail.com', 'trashmail.de', 'trashmail.io',
        'trashmail.me', 'trashmail.net', 'trashmailer.com', 'trbvm.com', 'wegwerfmail.de', 'wegwerfmail.net',
        'wegwerfmail.org', 'yopmail.com', 'yopmail.fr', 'yopmail.net', 'zetmail.com', 'zippymail.info',
    ],

];
