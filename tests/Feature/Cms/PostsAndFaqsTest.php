<?php

use App\Enums\Role;
use App\Models\ContentImage;
use App\Models\Faq;
use App\Models\Post;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
});

it('lists only published posts, newest first', function () {
    Post::factory()->create(['title' => ['en' => 'Older'], 'published_at' => now()->subDays(3)]);
    Post::factory()->create(['title' => ['en' => 'Newer'], 'published_at' => now()->subDay()]);
    Post::factory()->draft()->create(['title' => ['en' => 'Draft']]);
    Post::factory()->scheduled()->create(['title' => ['en' => 'Scheduled']]);

    $this->get(route('blog.index'))->assertInertia(fn (Assert $page) => $page
        ->component('Public/Blog/Index')
        ->has('posts.data', 2)
        ->where('posts.data.0.title', 'Newer')
        ->where('posts.data.1.title', 'Older'));
});

it('shows a published post and hides drafts and scheduled posts', function () {
    $published = Post::factory()->create(['title' => ['en' => 'Winners announced']]);
    $draft = Post::factory()->draft()->create();
    $scheduled = Post::factory()->scheduled()->create();

    $this->get(route('blog.show', $published->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('post.title', 'Winners announced')->where('seo.type', 'article'));

    $this->get(route('blog.show', $draft->slug))->assertNotFound();
    $this->get(route('blog.show', $scheduled->slug))->assertNotFound();
});

it('publishes a scheduled post when its time comes', function () {
    $post = Post::factory()->create(['published_at' => now()->addHour()]);

    $this->get(route('blog.show', $post->slug))->assertNotFound();

    $this->travel(2)->hours();

    $this->get(route('blog.show', $post->slug))->assertOk();
});

it('creates a post as the current author with plain-text excerpt', function () {
    $this->actingAs($this->manager)
        ->post(route('admin.posts.store'), [
            'title' => ['en' => 'Call for entries'],
            'excerpt' => ['en' => '<b>Entries</b> are open'],
            'body' => ['en' => '<div>Go!</div>'],
            'published_at' => '',
        ])
        ->assertSessionHasNoErrors();

    $post = Post::sole();

    expect($post->author_id)->toBe($this->manager->id)
        ->and($post->excerpt)->toBe('Entries are open')
        ->and($post->status())->toBe('Draft')
        ->and($post->slug)->toBe('call-for-entries');
});

it('manages FAQs with sanitized answers and reordering', function () {
    $this->actingAs($this->manager)
        ->post(route('admin.faqs.store'), [
            'question' => ['en' => 'Can I edit my entry?'],
            'answer' => ['en' => '<div>Yes, until the deadline.</div><script>x</script>'],
            'group' => ['en' => 'Entering'],
            'is_published' => '1',
        ])
        ->assertSessionHasNoErrors();

    $first = Faq::sole();
    expect($first->answer)->toBe('<div>Yes, until the deadline.</div>')->and($first->group)->toBe('Entering');

    $second = Faq::factory()->create(['sort_order' => 5]);

    $this->actingAs($this->manager)
        ->postJson(route('admin.faqs.reorder'), ['ids' => [$second->id, $first->id]])
        ->assertOk();

    expect(Faq::ordered()->pluck('id')->all())->toBe([$second->id, $first->id]);
});

it('stores editor images in medialibrary and returns their URL', function () {
    Storage::fake('public');

    $response = $this->actingAs($this->manager)
        ->postJson(route('admin.editor-images.store'), ['file' => UploadedFile::fake()->image('photo.jpg', 2400, 1600)])
        ->assertCreated()
        ->assertJsonStructure(['url', 'href']);

    expect(ContentImage::sole()->getFirstMedia(ContentImage::COLLECTION))->not->toBeNull()
        ->and($response->json('url'))->toContain('conversions');
});

it('rejects non-image editor uploads', function () {
    $this->actingAs($this->manager)
        ->postJson(route('admin.editor-images.store'), ['file' => UploadedFile::fake()->create('evil.svg', 5, 'image/svg+xml')])
        ->assertUnprocessable();
});
