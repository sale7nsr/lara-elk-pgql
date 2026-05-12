<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        $categories = Category::query()
            ->withCount('articles')
            ->orderByDesc('articles_count')
            ->paginate(24);

        return view('categories.index', compact('categories'));
    }

    public function show(string $slug): View
    {
        $category = Category::where('slug', $slug)->firstOrFail();

        $articles = $category->articles()
            ->with(['author', 'category'])
            ->withCount('comments')
            ->latest('published_at')
            ->paginate(12);

        return view('categories.show', compact('category', 'articles'));
    }
}
