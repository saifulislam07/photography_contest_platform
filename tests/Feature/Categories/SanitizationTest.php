<?php

use App\Models\Category;
use App\Models\Prize;
use App\Services\HtmlSanitizer;

it('strips scripts, event handlers and javascript links', function (string $dirty, string $mustNotContain) {
    $clean = app(HtmlSanitizer::class)->sanitize($dirty);

    expect((string) $clean)->not->toContain($mustNotContain);
})->with([
    'script tag' => ['<p>Hi</p><script>alert(1)</script>', '<script'],
    'script content' => ['<p>Hi</p><script>alert(1)</script>', 'alert(1)'],
    'onerror handler' => ['<img src=x onerror="alert(1)">', 'onerror'],
    'onclick handler' => ['<p onclick="steal()">Click</p>', 'onclick'],
    'javascript url' => ['<a href="javascript:alert(1)">x</a>', 'javascript:'],
    'iframe' => ['<iframe src="https://evil.example"></iframe>', '<iframe'],
    'style tag' => ['<style>body{display:none}</style><p>x</p>', '<style'],
    'inline style' => ['<p style="position:fixed">x</p>', 'style='],
]);

it('keeps safe formatting and links', function () {
    $clean = app(HtmlSanitizer::class)->sanitize(
        '<h2>Rules</h2><p><strong>Bold</strong> and <em>italic</em></p><ul><li>One</li></ul><a href="https://example.com">Link</a>'
    );

    expect($clean)->toContain('<h2>Rules</h2>')
        ->toContain('<strong>Bold</strong>')
        ->toContain('<em>italic</em>')
        ->toContain('<li>One</li>')
        ->toContain('href="https://example.com"')
        ->toContain('rel="noopener noreferrer"');
});

it('returns null for empty results', function () {
    expect(app(HtmlSanitizer::class)->sanitize('<script>x</script>'))->toBeNull()
        ->and(app(HtmlSanitizer::class)->sanitize(null))->toBeNull();
});

it('sanitizes category HTML on every save, in every locale', function () {
    $category = Category::factory()->create([
        'description' => ['en' => '<p>Nice</p><script>alert("x")</script>', 'bn' => '<p onclick="x()">বাংলা</p>'],
        'rules' => ['en' => '<p>Rule</p><img src=x onerror=alert(1)>'],
    ]);

    $fresh = $category->fresh();

    expect($fresh->getTranslation('description', 'en'))->toBe('<p>Nice</p>')
        ->and($fresh->getTranslation('description', 'bn'))->toBe('<p>বাংলা</p>')
        // Images are allowed (rich text editor), but never their event handlers.
        ->and($fresh->getTranslation('rules', 'en'))->toStartWith('<p>Rule</p>')->not->toContain('onerror')->not->toContain('alert');
});

it('sanitizes prize descriptions on save', function () {
    $prize = Prize::factory()->create(['description' => ['en' => '<p>Camera</p><script>x</script>']]);

    expect($prize->fresh()->getTranslation('description', 'en'))->toBe('<p>Camera</p>');
});
