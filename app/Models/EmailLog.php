<?php

namespace App\Models;

use App\Enums\EmailCategory;
use App\Enums\EmailStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One outgoing email (or one that was stopped before sending). Bounce and
 * complaint webhooks update the row by provider_message_id.
 *
 * @property EmailStatus $status
 * @property EmailCategory|null $category
 * @property Carbon|null $sent_at
 */
#[Fillable(['user_id', 'email', 'template_key', 'campaign_id', 'category', 'subject', 'status', 'provider_message_id', 'error', 'sent_at'])]
class EmailLog extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => EmailStatus::class,
            'category' => EmailCategory::class,
            'sent_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
