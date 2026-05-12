<?php

namespace App\Http\Controllers;

use App\Models\Author;
use Illuminate\View\View;

class AuthorController extends Controller
{
    public function index(): View
    {
        $authors = Author::query()
            ->withCount('articles')
            ->orderBy('name')
            ->paginate(24);

        return view('authors.index', compact('authors'));
    }

    public function show(int $id): View
    {
        $author = Author::findOrFail($id);

        $articles = $author->articles()
            ->with(['author', 'category'])
            ->withCount('comments')
            ->latest('published_at')
            ->paginate(9);

        return view('authors.show', compact('author', 'articles'));
    }
}
