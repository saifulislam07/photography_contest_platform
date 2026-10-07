<?php

namespace App\Models;

use App\Enums\CampaignSegment;
use App\Enums\CampaignStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A newsletter campaign (Phase 24): Markdown subject and body, a segment, a send time.
 * Sent through App\Mail\CampaignMail, which honours marketing opt-outs and the
 * suppression list; outcomes are counted from email_logs.campaign_id.
 *
 * @property CampaignSegment $segment
 * @property array{countries?: list<string>, categories?: list<int>}|null $segment_options
 * @property CampaignStatus $status
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
#[Fillable(['name', 'subject', 'body', 'segment', 'segment_options', 'scheduled_at'])]
class Campaign extends Model
{
    use LogsActivity;

    protected $attributes = ['status' => 'draft', 'recipients' => 0, 'unsubscribes' => 0];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'segment' => CampaignSegment::class,
            'segment_options' => 'array',
            'status' => CampaignStatus::class,
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'recipients' => 'integer',
            'unsubscribes' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('marketing')
            ->logOnly(['name', 'subject', 'segment', 'segment_options', 'status', 'scheduled_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<EmailLog, $this>
     */
    public function emailLogs(): HasMany
    {
        return $this->hasMany(EmailLog::class);
    }

    /**
     * Delivery outcomes from email_logs (bounces are updated there by the provider webhooks).
     *
     * @return array{recipients: int, sent: int, bounced: int, skipped: int, unsubscribed: int}
     */
    public function stats(): array
    {
        $byStatus = $this->emailLogs()->toBase()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return [
            'recipients' => $this->recipients,
            'sent' => (int) ($byStatus['sent'] ?? 0),
            'bounced' => (int) ($byStatus['bounced'] ?? 0) + (int) ($byStatus['complained'] ?? 0),
            'skipped' => (int) ($byStatus['suppressed'] ?? 0) + (int) ($byStatus['opted_out'] ?? 0) + (int) ($byStatus['disabled'] ?? 0),
            'unsubscribed' => $this->unsubscribes,
        ];
    }
}
