<?php

namespace App\Mail;

use App\Models\Order;
use App\Models\OrderItem;

/**
 * Submission confirmation: the entries of a completed order, by code and title.
 */
class EntriesSubmitted extends TemplateMailable
{
    public function __construct(public Order $order)
    {
        parent::__construct();
    }

    public function templateKey(): string
    {
        return 'entry.submitted';
    }

    public function variables(): array
    {
        $order = $this->order->loadMissing(['user', 'edition', 'items.entry.category']);

        return [
            'name' => $order->user->name,
            'edition_name' => $order->edition->name,
            'entry_count' => $order->items->count(),
            'entries' => $order->items->map(function (OrderItem $item) {
                $entry = $item->entry;

                return trim("{$entry->code} — ".($entry->title ?: __('Untitled'))." ({$entry->category->name})");
            })->all(),
            'entries_url' => route('account.entries.index'),
        ];
    }
}
