<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PostRequest;
use App\Models\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

class PostController extends Controller
{
    public function index(): View
    {
        return view('admin::cms.posts.index', [
            'posts' => Post::query()->with('author')->orderByRaw('published_at is null desc')->latest('published_at')->latest('id')->paginate(25),
        ]);
    }

    public function create(): View
    {
        return view('admin::cms.posts.form', ['post' => new Post]);
    }

    public function store(PostRequest $request): RedirectResponse
    {
        $post = new Post($request->postData());
        $post->author_id = $request->user()?->id;
        $post->save();

        $this->syncCover($request, $post);

        return redirect()->route('admin.posts.edit', $post)->with('status', 'Post created.');
    }

    public function edit(Post $post): View
    {
        return view('admin::cms.posts.form', ['post' => $post]);
    }

    public function update(PostRequest $request, Post $post): RedirectResponse
    {
        $post->update($request->postData());
        $this->syncCover($request, $post);

        return redirect()->route('admin.posts.edit', $post)->with('status', 'Post saved.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        $post->delete();

        return redirect()->route('admin.posts.index')->with('status', 'Post deleted.');
    }

    private function syncCover(PostRequest $request, Post $post): void
    {
        if ($request->hasFile('cover')) {
            $post->addMediaFromRequest('cover')->toMediaCollection(Post::COVER);
        } elseif ($request->boolean('remove_cover')) {
            $post->clearMediaCollection(Post::COVER);
        }
    }
}
