<?php

use App\Enums\Role;
use App\Models\Edition;
use App\Models\JuryMember;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->edition = Edition::factory()->create();
    $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
});

it('adds a jury member with photo and sanitized bio', function () {
    Storage::fake('public');

    $this->actingAs($this->manager)
        ->post(route('admin.editions.jury.store', $this->edition), [
            'name' => 'Ada Lens',
            'country' => 'BD',
            'title' => ['en' => 'Documentary photographer'],
            'bio' => ['en' => '<div>Award-winning.</div><script>x</script>'],
            'website' => 'https://ada.example.com',
            'is_published' => '1',
            'photo' => UploadedFile::fake()->image('ada.jpg', 900, 900),
        ])
        ->assertRedirect(route('admin.editions.jury.index', $this->edition))
        ->assertSessionHasNoErrors();

    $member = JuryMember::sole();

    expect($member->edition_id)->toBe($this->edition->id)
        ->and($member->bio)->toBe('<div>Award-winning.</div>')
        ->and($member->is_published)->toBeTrue()
        ->and($member->getFirstMedia(JuryMember::PHOTO))->not->toBeNull()
        ->and($member->toPublicArray()['photo']['srcset'])->toContain('400w')->toContain('800w');
});

it('validates country and website', function () {
    $this->actingAs($this->manager)
        ->post(route('admin.editions.jury.store', $this->edition), ['name' => 'X', 'country' => 'ZZ', 'website' => 'javascript:alert(1)'])
        ->assertSessionHasErrors(['country', 'website']);
});

it('reorders jury members of the edition', function () {
    [$a, $b] = JuryMember::factory()->for($this->edition)->count(2)->sequence(['sort_order' => 1], ['sort_order' => 2])->create();

    $this->actingAs($this->manager)
        ->postJson(route('admin.editions.jury.reorder', $this->edition), ['ids' => [$b->id, $a->id]])
        ->assertOk();

    expect($this->edition->juryMembers()->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('scopes jury members to their edition', function () {
    $foreign = JuryMember::factory()->create();

    $this->actingAs($this->manager)->get(route('admin.editions.jury.edit', [$this->edition, $foreign]))->assertNotFound();
});

it('forbids roles without judging permissions', function () {
    $support = User::factory()->withRole(Role::Support)->withTwoFactor()->create();

    $this->actingAs($support)->get(route('admin.editions.jury.index', $this->edition))->assertForbidden();
});
