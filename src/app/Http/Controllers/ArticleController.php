<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ArticleController extends Controller
{
    private const COMMENTS_PER_PAGE = 20;

    public function index(): View
    {
        $articles = Article::query()
            ->with(['author', 'category'])
            ->withCount('comments')
            ->latest('published_at')
            ->paginate(12);

        return view('articles.index', compact('articles'));
    }

    public function show(Request $request, string $slug): View
    {
        $article = Article::query()
            ->with(['author', 'category'])
            ->where('slug', $slug)
            ->firstOrFail();

        $page = $this->resolveCommentsPage($request, $article);

        $comments = $article->comments()
            ->orderByDesc('id')
            ->paginate(self::COMMENTS_PER_PAGE, ['*'], 'page', $page)
            ->withQueryString();

        return view('articles.show', compact('article', 'comments'));
    }

    /**
     * Resolve which comments-page to render. Honors ?page=… directly; otherwise,
     * if ?comment={id} points at a comment of this article, computes the page
     * that contains it so deep-links from search hits land in the right place.
     */
    private function resolveCommentsPage(Request $request, Article $article): int
    {
        if ($request->filled('page')) {
            return max(1, $request->integer('page'));
        }

        $target = $request->integer('comment');
        if ($target <= 0) {
            return 1;
        }

        if (! $article->comments()->whereKey($target)->exists()) {
            return 1;
        }

        $position = $article->comments()->where('id', '>', $target)->count() + 1;

        return max(1, (int) ceil($position / self::COMMENTS_PER_PAGE));
    }
}
