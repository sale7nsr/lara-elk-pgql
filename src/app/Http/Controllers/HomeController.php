<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Author;
use App\Models\Category;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $latestArticles = Article::query()
            ->with(['author', 'category'])
            ->withCount('comments')
            ->latest('published_at')
            ->take(6)
            ->get();

        $topCategories = Category::query()
            ->withCount('articles')
            ->orderByDesc('articles_count')
            ->take(12)
            ->get();

        $stats = [
            'articles'   => Article::count(),
            'authors'    => Author::count(),
            'categories' => Category::count(),
        ];

        return view('home', compact('latestArticles', 'topCategories', 'stats'));
    }
}
