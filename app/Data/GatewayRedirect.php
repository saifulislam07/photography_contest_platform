<?php

namespace App\Data;

/**
 * Where to send the entrant to pay: a GET url, or a POST form with fields.
 */
final readonly class GatewayRedirect
{
    /**
     * @param  array<string, string>  $fields  POST fields (auto-submitted form)
     */
    public function __construct(
        public string $url,
        public string $method = 'GET',
        public array $fields = [],
    ) {
        //
    }
}
