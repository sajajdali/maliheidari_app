<?php

namespace App\Http\Controllers\Client;

use App\Domain\Content\Models\Article;
use App\Domain\Content\Models\ArticleCategory;
use App\Domain\Content\Models\ArticleView;
use App\Domain\Content\Models\FeaturedArticle;
use App\Http\Controllers\Controller;
use App\Services\Media\SignedMediaUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ClientArticleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $categorySlug = $request->query('category');
        $kind = $request->query('kind');
        $search = trim((string) $request->query('q', ''));

        $query = Article::with('category', 'author:id,name')
            ->where('status', 'published')
            ->orderByDesc('published_at');

        if ($categorySlug && $categorySlug !== 'all') {
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
        }

        if ($kind && in_array($kind, ['text', 'video'], true)) {
            $query->where('kind', $kind);
        }

        if ($search !== '') {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")->orWhere('summary', 'like', "%{$search}%"));
        }

        $today = now(config('services.clinic.timezone', 'Asia/Tehran'))->toDateString();
        $featuredId = FeaturedArticle::whereDate('day', '<=', $today)->orderByDesc('day')->value('article_id');

        $articles = $query->limit(60)->get()->map(fn (Article $a) => $this->serializeSummary($a, $featuredId));

        $categories = ArticleCategory::withCount(['articles' => fn ($q) => $q->where('status', 'published')])
            ->orderBy('position')
            ->get(['id', 'slug', 'name']);

        return response()->json([
            'categories' => $categories,
            'articles' => $articles,
        ]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $article = Article::with('category', 'author:id,name')
            ->where('slug', $slug)
            ->where('status', 'published')
            ->firstOrFail();

        $client = $request->user();
        if ($client) {
            $view = ArticleView::firstOrCreate(
                ['article_id' => $article->id, 'client_id' => $client->id],
                ['viewed_at' => now()]
            );
            if ($view->wasRecentlyCreated) {
                $article->increment('views_count');
            }
        }

        $today = now(config('services.clinic.timezone', 'Asia/Tehran'))->toDateString();
        $featuredId = FeaturedArticle::whereDate('day', '<=', $today)->orderByDesc('day')->value('article_id');

        $related = Article::with('category')
            ->where('status', 'published')
            ->where('id', '!=', $article->id)
            ->where('category_id', $article->category_id)
            ->orderByDesc('published_at')
            ->limit(3)
            ->get()
            ->map(fn (Article $a) => $this->serializeSummary($a, $featuredId));

        return response()->json([
            'article' => array_merge($this->serializeSummary($article, $featuredId), [
                'body' => $article->body,
                'video_url' => $article->video_url ?: ($article->video_path ? SignedMediaUrl::forPath($article->video_path) : null),
            ]),
            'related' => $related,
        ]);
    }

    private function serializeSummary(Article $a, ?int $featuredId): array
    {
        return [
            'id' => $a->id,
            'slug' => $a->slug,
            'kind' => $a->kind ?: 'text',
            'title' => $a->title,
            'summary' => $a->summary,
            'cover_url' => $a->cover_path ? SignedMediaUrl::forPath($a->cover_path) : '/assets/2868d8d23f989ae00bfdeaca8e32cc49.jpg',
            'duration_sec' => $a->duration_sec,
            'read_minutes' => $a->read_minutes,
            'views_count' => $a->views_count,
            'published_at' => $a->published_at?->toIso8601String(),
            'author_name' => $a->author?->name ?? 'دکتر حیدری',
            'is_featured_today' => $featuredId !== null && $a->id === $featuredId,
            'category' => $a->category ? [
                'id' => $a->category->id,
                'slug' => $a->category->slug,
                'name' => $a->category->name,
            ] : null,
        ];
    }
}
