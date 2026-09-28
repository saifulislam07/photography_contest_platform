<?php

/*
 * Child process for InvoiceNumberConcurrencyTest: boots the app against the test
 * database and takes N invoice numbers, each in its own transaction (like real
 * checkouts), printing them as JSON.
 */

use App\Enums\InvoiceType;
use App\Services\Billing\InvoiceNumbers;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$count = (int) ($argv[1] ?? 25);
$issuedAt = CarbonImmutable::parse('2999-06-01'); // isolated prefix INV-2999
$numbers = [];

for ($i = 0; $i < $count; $i++) {
    $numbers[] = DB::transaction(function () use ($issuedAt) {
        $number = app(InvoiceNumbers::class)->next(InvoiceType::Invoice, $issuedAt);
        usleep(random_int(0, 3000)); // hold the lock a moment, like creating the invoice row

        return $number;
    });
}

echo json_encode($numbers);
