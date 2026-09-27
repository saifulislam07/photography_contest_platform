<?php

namespace App\Enums;

enum UploadStatus: string
{
    /** Multipart upload started; parts are being sent by the browser. */
    case Pending = 'pending';
    /** Object complete in storage, waiting for processing (Phase 8B). */
    case Uploaded = 'uploaded';
    case Processing = 'processing';
    /** Validated and derivatives generated — can be used in an entry. */
    case Ready = 'ready';
    /** Violates the category rules (reason in rejection_reason). */
    case Rejected = 'rejected';
    /** Processing failed for technical reasons. */
    case Failed = 'failed';

    public function isFinal(): bool
    {
        return in_array($this, [self::Ready, self::Rejected, self::Failed], true);
    }
}
