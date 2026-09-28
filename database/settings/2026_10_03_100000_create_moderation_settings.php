<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        // Reason templates offered when rejecting or disqualifying an entry (Settings → Moderation).
        $this->migrator->add('moderation.reject_reasons', [
            'The image does not fit the category brief.',
            'The image does not meet the technical requirements (size, format or colour mode).',
            'The entry contains a watermark, signature or border.',
            'The entry contains offensive or inappropriate content.',
        ]);
        $this->migrator->add('moderation.disqualify_reasons', [
            'The image was published or awarded before the entry deadline, which the rules do not allow.',
            'The original file could not be verified.',
            'The editing goes beyond what the category rules allow.',
            'Undeclared use of generative AI.',
            'The entrant is not the author of the image.',
        ]);
    }
};
