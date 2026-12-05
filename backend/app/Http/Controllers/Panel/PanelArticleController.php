<?php

namespace App\Http\Controllers\Panel;

use App\Domain\Content\Models\Article;
use App\Domain\Content\Models\ArticleCategory;
use App\Domain\Content\Models\FeaturedArticle;
use App\Http\Controllers\Controller;
use App\Services\Media\SignedMediaUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PanelArticleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->toDateString();
        $tomorrow = now($tz)->addDay()->toDateString();

        $query = Article::with('category:id,slug,name', 'author:id,name')
            ->orderByDesc('id');

        if ($status = $request->query('status')) {
            if ($status !== 'all') {
                $query->where('status', $status);
            }
        }

        if ($kind = $request->query('kind')) {
            if ($kind !== 'all') {
                $query->where('kind', $kind);
            }
        }

        if ($catId = $request->query('category_id')) {
            $query->where('category_id', (int) $catId);
        }

        if ($q = trim((string) $request->query('q', ''))) {
            $query->where('title', 'like', "%{$q}%");
        }

        $featuredToday = FeaturedArticle::with('article:id,title,slug')->whereDate('day', $today)->first()
            ?? FeaturedArticle::with('article:id,title,slug')->orderByDesc('day')->first();
        $featuredTomorrow = FeaturedArticle::with('article:id,title,slug')->whereDate('day', $tomorrow)->first();

        $categories = ArticleCategory::withCount('articles')->orderBy('position')->get();

        $articles = $query->limit(100)->get()->map(fn (Article $a) => $this->serialize($a, $featuredToday?->article_id));

        return response()->json([
            'articles' => $articles,
            'categories' => $categories,
            'featured_today' => $featuredToday,
            'featured_tomorrow' => $featuredTomorrow,
        ]);
    }

    public function show(Article $article): JsonResponse
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $today = now($tz)->toDateString();
        $featuredToday = FeaturedArticle::whereDate('day', $today)->first();

        return response()->json([
            'article' => $this->serialize($article->load('category', 'author:id,name'), $featuredToday?->article_id),
            'categories' => ArticleCategory::withCount('articles')->orderBy('position')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'exists:article_categories,id'],
            'kind' => ['nullable', 'in:text,video'],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:160', 'unique:articles,slug'],
            'summary' => ['nullable', 'string', 'max:320'],
            'body' => ['required', 'string'],
            'read_minutes' => ['nullable', 'integer', 'min:1', 'max:60'],
            'duration_sec' => ['nullable', 'integer', 'min:1', 'max:7200'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'cover_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,bmp,avif', 'max:8192'],
            'status' => ['required', 'in:draft,scheduled,published'],
            'published_at' => ['nullable', 'date'],
            'notify_clients' => ['sometimes', 'boolean'],
            'feature_today' => ['sometimes', 'boolean'],
        ]);

        $slug = $data['slug'] ?? (Str::slug($data['title'], '-', null) ?: 'article-'.time());
        if (Article::where('slug', $slug)->exists()) {
            $slug .= '-'.random_int(100, 999);
        }

        $coverPath = null;
        if ($request->hasFile('cover_file')) {
            $coverPath = app(\App\Services\Media\ImageOptimizer::class)->store($request->file('cover_file'), 'articles/covers', 'cover')['path'];
        }

        $article = Article::create([
            'category_id' => $data['category_id'],
            'author_staff_id' => $request->user()->id,
            'kind' => $data['kind'] ?? 'text',
            'title' => $data['title'],
            'slug' => $slug,
            'summary' => $data['summary'] ?? null,
            'body' => $data['body'],
            'cover_path' => $coverPath,
            'video_url' => $data['video_url'] ?? null,
            'duration_sec' => $data['duration_sec'] ?? null,
            'read_minutes' => $data['read_minutes'] ?? max(1, (int) ceil(str_word_count(strip_tags($data['body'])) / 160)),
            'status' => $data['status'],
            'published_at' => $data['status'] === 'published' ? ($data['published_at'] ?? now()) : ($data['published_at'] ?? null),
            'notify_clients' => (bool) ($data['notify_clients'] ?? false),
        ]);

        if (! empty($data['feature_today'])) {
            $today = now(config('services.clinic.timezone', 'Asia/Tehran'))->toDateString();
            FeaturedArticle::updateOrCreate(['day' => $today], ['article_id' => $article->id, 'set_by_staff_id' => $request->user()->id]);
        }

        return response()->json(['article' => $this->serialize($article->load('category'), ! empty($data['feature_today']) ? $article->id : null)], 201);
    }

    public function update(Request $request, Article $article): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['sometimes', 'integer', 'exists:article_categories,id'],
            'kind' => ['sometimes', 'in:text,video'],
            'title' => ['sometimes', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:320'],
            'body' => ['sometimes', 'string'],
            'read_minutes' => ['nullable', 'integer', 'min:1', 'max:60'],
            'duration_sec' => ['nullable', 'integer', 'min:1', 'max:7200'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'cover_file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,bmp,avif', 'max:8192'],
            'status' => ['sometimes', 'in:draft,scheduled,published'],
            'published_at' => ['nullable', 'date'],
            'notify_clients' => ['sometimes', 'boolean'],
            'feature_today' => ['sometimes', 'boolean'],
        ]);

        if (($data['status'] ?? null) === 'published' && ! $article->published_at) {
            $data['published_at'] = now();
        }

        $payload = collect($data)->except(['feature_today', 'cover_file'])->all();
        if ($request->hasFile('cover_file')) {
            $payload['cover_path'] = app(\App\Services\Media\ImageOptimizer::class)->store($request->file('cover_file'), 'articles/covers', 'cover')['path'];
        }

        $article->update($payload);

        if (! empty($data['feature_today'])) {
            $today = now(config('services.clinic.timezone', 'Asia/Tehran'))->toDateString();
            FeaturedArticle::updateOrCreate(['day' => $today], ['article_id' => $article->id, 'set_by_staff_id' => $request->user()->id]);
        }

        return response()->json(['article' => $this->serialize($article->fresh('category'), ! empty($data['feature_today']) ? $article->id : null)]);
    }

    public function toggleFeatured(Request $request, Article $article): JsonResponse
    {
        $tz = config('services.clinic.timezone', 'Asia/Tehran');
        $day = $request->input('day', 'today') === 'tomorrow'
            ? now($tz)->addDay()->toDateString()
            : now($tz)->toDateString();

        $featured = FeaturedArticle::updateOrCreate(
            ['day' => $day],
            ['article_id' => $article->id, 'set_by_staff_id' => $request->user()->id]
        );

        return response()->json(['featured' => $featured->load('article:id,title,slug')]);
    }

    public function storeCategory(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'slug' => ['nullable', 'string', 'max:80', 'unique:article_categories,slug'],
            'color' => ['nullable', 'string', 'max:20'],
        ]);

        $slug = $data['slug'] ?? (Str::slug($data['name'], '-', null) ?: 'cat-'.time());
        if (ArticleCategory::where('slug', $slug)->exists()) {
            $slug .= '-'.random_int(10, 99);
        }

        $cat = ArticleCategory::create([
            'name' => $data['name'],
            'slug' => $slug,
            'color' => $data['color'] ?? '#2D6A4F',
            'position' => (int) ArticleCategory::max('position') + 1,
        ]);

        return response()->json(['category' => $cat], 201);
    }

    public function destroy(Article $article): JsonResponse
    {
        $article->delete();

        return response()->json(['ok' => true]);
    }

    private function serialize(Article $a, ?int $featuredId): array
    {
        return array_merge($a->toArray(), [
            'cover_url' => $a->cover_path ? SignedMediaUrl::forPath($a->cover_path) : null,
            'is_featured_today' => $featuredId !== null && $a->id === $featuredId,
        ]);
    }
}
