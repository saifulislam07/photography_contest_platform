<?php

use App\Models\Category;
use App\Models\Edition;
use App\Models\JuryMember;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('seeds a complete, browsable demo site', function () {
    Storage::fake('public');

    // Never hit the network: every "download" returns a small JPEG.
    ob_start();
    imagejpeg(imagecreatetruecolor(64, 48));
    $jpeg = (string) ob_get_clean();
    Http::fake(['*' => Http::response($jpeg, 200, ['Content-Type' => 'image/jpeg'])]);

    $this->app->bind(DemoSeeder::class, function () {
        $seeder = new DemoSeeder;
        $seeder->photographerCount = 12;
        $seeder->subscriberCount = 10;
        $seeder->notifyCount = 5;
        $seeder->messageCount = 3;
        $seeder->imageCacheDir = storage_path('framework/testing/demo-images');

        return $seeder;
    });

    $this->seed(DemoSeeder::class);

    expect(Edition::count())->toBe(3)
        ->and(Edition::where('is_active', true)->count())->toBe(1)
        ->and(Category::count())->toBe(30)
        ->and(JuryMember::count())->toBeGreaterThan(0)
        ->and(Post::count())->toBeGreaterThan(5)
        ->and(User::where('email', DemoSeeder::ADMIN_EMAIL)->first()?->isSuperAdmin())->toBeTrue();

    $this->get('/')->assertOk();
    $this->get('/categories')->assertOk();
    $this->get('/jury')->assertOk();
});

it('refuses to run in production', function () {
    $this->app['env'] = 'production';

    expect(fn () => (new DemoSeeder)->run())->toThrow(RuntimeException::class);
});
