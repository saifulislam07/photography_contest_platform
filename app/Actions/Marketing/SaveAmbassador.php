<?php

namespace App\Actions\Marketing;

use App\Enums\Role;
use App\Models\Ambassador;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;

/**
 * Creates or updates an ambassador (Phase 24): the account gets the "ambassador" role, the
 * page its code, headline, quote, discount and photo (scaled to 1200 px on the public disk).
 */
class SaveAmbassador
{
    public function __construct(private readonly ImageManager $images)
    {
        //
    }

    /**
     * @param  array{code: string, headline?: string|null, quote?: string|null, discount_percent?: int|null, is_active?: bool}  $data
     */
    public function handle(User $user, ?Ambassador $ambassador, array $data, ?UploadedFile $photo, User $actor): Ambassador
    {
        $ambassador ??= new Ambassador;
        $ambassador->fill($data);
        $ambassador->user_id = $user->id;

        if ($photo !== null) {
            $old = $ambassador->photo_path;
            $path = 'ambassadors/'.Str::slug($data['code']).'-'.Str::lower(Str::random(8)).'.jpg';
            Storage::disk('public')->put($path, (string) $this->images->decodePath($photo->getRealPath())->scaleDown(1200, 1500)->encode(new JpegEncoder(quality: 84)));
            $ambassador->photo_path = $path;

            if ($old) {
                Storage::disk('public')->delete($old);
            }
        }

        $ambassador->save();

        if (! $user->hasRole(Role::Ambassador->value)) {
            $user->assignRole(Role::Ambassador->value);
            activity('marketing')->causedBy($actor)->performedOn($user)->event('ambassador_role_given')->log("{$user->name} is now an ambassador");
        }

        return $ambassador;
    }
}
