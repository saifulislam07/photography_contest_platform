<?php

use App\Enums\Role;
use App\Http\Requests\Admin\PrizeRequest;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Prize;
use App\Models\User;

beforeEach(function () {
    $this->edition = Edition::factory()->create(['default_currency' => 'USD']);
    $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
});

it('converts major units to minor units without floating point errors', function (string $input, int $minor) {
    expect(PrizeRequest::toMinorUnits($input))->toBe($minor);
})->with([
    ['1500', 150000],
    ['1500.5', 150050],
    ['1500.50', 150050],
    ['0.29', 29],
    ['19.99', 1999],
    ['0', 0],
]);

it('creates a category prize with cash in minor units', function () {
    $category = Category::factory()->for($this->edition)->create();

    $this->actingAs($this->manager)
        ->post(route('admin.editions.prizes.store', $this->edition), [
            'category_id' => $category->id,
            'title' => ['en' => 'Category Winner'],
            'description' => ['en' => '<p>Trophy</p><script>x</script>'],
            'rank' => 1,
            'cash_amount' => '2500.75',
            'currency' => 'USD',
        ])
        ->assertSessionHasNoErrors();

    $prize = Prize::sole();

    expect($prize->category_id)->toBe($category->id)
        ->and($prize->edition_id)->toBe($this->edition->id)
        ->and($prize->cash_amount)->toBe(250075)
        ->and($prize->formattedCash())->toBe('USD 2,500.75')
        ->and($prize->getTranslation('description', 'en'))->toBe('<p>Trophy</p>');
});

it('creates an overall prize without cash', function () {
    $this->actingAs($this->manager)
        ->post(route('admin.editions.prizes.store', $this->edition), [
            'category_id' => '',
            'title' => ['en' => 'Photographer of the Year'],
            'rank' => 1,
            'cash_amount' => '',
            'currency' => 'USD',
        ])
        ->assertSessionHasNoErrors();

    $prize = Prize::sole();

    expect($prize->isOverall())->toBeTrue()
        ->and($prize->cash_amount)->toBeNull()
        ->and($prize->currency)->toBeNull();
});

it('rejects a category from another edition', function () {
    $foreign = Category::factory()->create();

    $this->actingAs($this->manager)
        ->post(route('admin.editions.prizes.store', $this->edition), [
            'category_id' => $foreign->id,
            'title' => ['en' => 'Sneaky'],
            'rank' => 1,
        ])
        ->assertSessionHasErrors('category_id');
});

it('validates the cash amount format and currency', function (array $data, string $field) {
    $this->actingAs($this->manager)
        ->post(route('admin.editions.prizes.store', $this->edition), ['title' => ['en' => 'X'], 'rank' => 1, ...$data])
        ->assertSessionHasErrors($field);
})->with([
    'too many decimals' => [['cash_amount' => '10.999', 'currency' => 'USD'], 'cash_amount'],
    'negative' => [['cash_amount' => '-5', 'currency' => 'USD'], 'cash_amount'],
    'text' => [['cash_amount' => 'ten', 'currency' => 'USD'], 'cash_amount'],
    'unknown currency' => [['cash_amount' => '10', 'currency' => 'EUR'], 'currency'],
]);

it('groups prizes by category on the index', function () {
    $category = Category::factory()->for($this->edition)->create(['name' => ['en' => 'Landscape']]);
    Prize::factory()->for($this->edition)->create(['title' => ['en' => 'Grand Prize'], 'category_id' => null]);
    Prize::factory()->for($this->edition)->create(['title' => ['en' => 'Landscape Winner'], 'category_id' => $category->id]);

    $this->actingAs($this->manager)
        ->get(route('admin.editions.prizes.index', $this->edition))
        ->assertOk()
        ->assertSeeInOrder(['Overall prizes', 'Grand Prize', 'Landscape', 'Landscape Winner']);
});

it('scopes prizes to their edition', function () {
    $foreign = Prize::factory()->create();

    $this->actingAs($this->manager)
        ->get(route('admin.editions.prizes.edit', [$this->edition, $foreign]))
        ->assertNotFound();
});
