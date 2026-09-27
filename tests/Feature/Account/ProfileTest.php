<?php

use App\Models\Profile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->user = User::factory()->create(['country' => 'BD']);
});

function profilePayload(array $overrides = []): array
{
    return [
        'display_name' => 'Ayesha R.',
        'country' => 'BD',
        'city' => 'Dhaka',
        'bio' => 'Street photographer.',
        'website' => 'https://ayesha.example.com',
        'instagram' => '',
        'date_of_birth' => '1995-06-15',
        'phone' => '+880 1711 000000',
        ...$overrides,
    ];
}

it('shows the profile with a completeness checklist', function () {
    $this->actingAs($this->user)
        ->get(route('account.profile'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/Profile')
            ->where('profile.country', 'BD')
            ->where('completeness', 14) // only the country (1 of 7)
            ->has('checklist', 7));
});

it('updates the profile and reports completeness', function () {
    $this->actingAs($this->user)->post(route('account.profile.update'), profilePayload())->assertSessionHasNoErrors();

    $profile = $this->user->fresh()->profile;

    expect($profile->display_name)->toBe('Ayesha R.')
        ->and($profile->city)->toBe('Dhaka')
        ->and($profile->date_of_birth->toDateString())->toBe('1995-06-15')
        // everything except the photo
        ->and($profile->completeness($this->user->fresh()))->toBe(86);
});

it('updates the country on the user', function () {
    $this->actingAs($this->user)->post(route('account.profile.update'), profilePayload(['country' => 'GB']));

    expect($this->user->fresh()->country)->toBe('GB');
});

it('normalises Instagram handles', function (string $input, ?string $stored) {
    $this->actingAs($this->user)->post(route('account.profile.update'), profilePayload(['instagram' => $input]));

    expect($this->user->fresh()->profile->instagram)->toBe($stored);
})->with([
    ['@ayesha.photo', 'ayesha.photo'],
    ['https://www.instagram.com/ayesha_r/', 'ayesha_r'],
    ['instagram.com/ayesha?hl=en', 'ayesha'],
    ['not a handle!', null],
]);

it('uploads and removes an avatar', function () {
    Storage::fake('public');

    $this->actingAs($this->user)->post(route('account.profile.update'), profilePayload([
        'avatar' => UploadedFile::fake()->image('me.jpg', 600, 600),
    ]))->assertSessionHasNoErrors();

    $profile = $this->user->fresh()->profile;
    expect($profile->getFirstMedia(Profile::AVATAR))->not->toBeNull()
        ->and($profile->completeness($this->user->fresh()))->toBe(100);

    $this->actingAs($this->user)->post(route('account.profile.update'), profilePayload(['remove_avatar' => '1']));

    expect($profile->fresh()->getFirstMedia(Profile::AVATAR))->toBeNull();
});

it('validates the profile', function (array $overrides, string $field) {
    $this->actingAs($this->user)
        ->post(route('account.profile.update'), profilePayload($overrides))
        ->assertSessionHasErrors($field);
})->with([
    'future birth date' => [['date_of_birth' => now()->addDay()->toDateString()], 'date_of_birth'],
    'bad website' => [['website' => 'javascript:alert(1)'], 'website'],
    'bad phone' => [['phone' => 'call me maybe'], 'phone'],
    'unknown country' => [['country' => 'XX'], 'country'],
    'long bio' => [['bio' => str_repeat('a', 1001)], 'bio'],
    'tiny avatar' => [['avatar' => UploadedFile::fake()->image('a.jpg', 50, 50)], 'avatar'],
]);

it('logs profile changes without personal data values', function () {
    $this->actingAs($this->user)->post(route('account.profile.update'), profilePayload());

    $activity = Activity::where('log_name', 'profile')->latest('id')->first();

    expect($activity)->not->toBeNull()
        ->and(json_encode($activity->attribute_changes ?? $activity->properties))->not->toContain('1995-06-15')
        ->not->toContain('1711');
});
