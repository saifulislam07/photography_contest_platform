<?php

use App\Enums\Role;
use App\Enums\UploadStatus;
use App\Models\Upload;
use App\Models\User;
use App\Services\Uploads\PrivateMediaUrls;
use App\Settings\WatermarkSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(
        fn (string $path, DateTimeInterface $expires) => "https://signed.test/{$path}?expires={$expires->getTimestamp()}"
    );

    $this->owner = User::factory()->create();
    $this->upload = Upload::factory()->for($this->owner)->status(UploadStatus::Ready)->create();
    $this->urls = app(PrivateMediaUrls::class);
});

it('signs short-lived URLs for the owner', function () {
    $this->travelTo('2026-09-01 12:00:00');

    $url = $this->urls->url($this->owner, $this->upload, 'thumb');

    expect($url)->toBe("https://signed.test/thumbs/{$this->upload->id}.jpg?expires=".now()->addMinutes(10)->getTimestamp())
        ->and($this->urls->url($this->owner, $this->upload, 'preview'))->toContain("previews/{$this->upload->id}.jpg");
});

it('refuses other photographers and judges', function (Role $role) {
    $viewer = User::factory()->withRole($role)->create();

    expect($this->urls->url($viewer, $this->upload, 'thumb'))->toBeNull()
        ->and($this->urls->url(null, $this->upload, 'thumb'))->toBeNull();
})->with([Role::Photographer, Role::Judge]);

it('lets staff with entries.view see private derivatives', function () {
    $manager = User::factory()->withRole(Role::ContestManager)->create();

    expect($this->urls->url($manager, $this->upload, 'preview'))->not->toBeNull();
});

it('signs nothing before processing finished or for unknown kinds', function () {
    $pending = Upload::factory()->for($this->owner)->status(UploadStatus::Uploaded)->create();

    expect($this->urls->url($this->owner, $pending, 'thumb'))->toBeNull()
        ->and($this->urls->url($this->owner, $this->upload, 'original'))->toBeNull()
        ->and($this->urls->url($this->owner, $this->upload, 'public'))->toBeNull();
});

it('returns the thumbnail URL with the upload status', function () {
    $this->actingAs($this->owner)
        ->getJson(route('uploads.show', $this->upload))
        ->assertOk()
        ->assertJsonPath('upload.status', 'ready')
        ->assertJsonPath('upload.thumbUrl', fn (string $url) => str_contains($url, "thumbs/{$this->upload->id}.jpg"));
});

it('saves watermark settings from the admin', function () {
    Storage::fake('public');
    $admin = User::factory()->withRole(Role::SuperAdmin)->withTwoFactor()->create();

    $this->actingAs($admin)->get(route('admin.settings.watermark'))->assertOk();

    $this->actingAs($admin)->put(route('admin.settings.watermark.update'), [
        'image' => UploadedFile::fake()->image('mark.png', 300, 100),
        'position' => 'top-left',
        'opacity' => 40,
        'scale' => 25,
    ])->assertSessionHasNoErrors();

    $settings = app(WatermarkSettings::class)->refresh();

    expect($settings->position)->toBe('top-left')
        ->and($settings->opacity)->toBe(40)
        ->and($settings->scale)->toBe(25)
        ->and($settings->image)->toStartWith('watermark/');
    Storage::disk('public')->assertExists($settings->image);

    $this->actingAs($admin)->put(route('admin.settings.watermark.update'), [
        'position' => 'middle', 'opacity' => 150, 'scale' => 1,
        'image' => UploadedFile::fake()->create('mark.svg', 3, 'image/svg+xml'),
    ])->assertSessionHasErrors(['position', 'opacity', 'scale', 'image']);
});
