<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads of the entrant's own invoices and credit notes.
 */
class InvoiceController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice): StreamedResponse
    {
        abort_unless($invoice->order()->where('user_id', $request->user()?->id)->exists(), 404);
        abort_if($invoice->path === null, 404, __('The PDF is still being generated. Try again in a minute.'));

        return Storage::disk($invoice->disk)->download($invoice->path, $invoice->filename());
    }
}
