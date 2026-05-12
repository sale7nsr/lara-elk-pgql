@extends('layouts.app')
@section('title', 'Home — laravel + elk')

@section('content')
<section class="mb-10 rounded-2xl bg-gradient-to-br from-emerald-500 to-teal-600 px-8 py-12 text-white shadow-md">
    <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">Browse the corpus</h1>
    <p class="mt-2 max-w-2xl text-emerald-50">
        Articles, authors, categories and comments — searchable per-model and globally via Elasticsearch.
        Try typing in the bar above, or jump in below.
    </p>
    <div class="mt-6 flex flex-wrap gap-3 text-sm">
        <a href="{{ url('/articles') }}" class="rounded-md bg-white px-4 py-2 font-medium text-emerald-700 hover:bg-emerald-50">Articles ({{ $stats['articles'] }})</a>
        <a href="{{ url('/authors') }}"  class="rounded-md bg-white/10 px-4 py-2 font-medium text-white ring-1 ring-white/30 hover:bg-white/20">Authors ({{ $stats['authors'] }})</a>
        <a href="{{ url('/categories') }}" class="rounded-md bg-white/10 px-4 py-2 font-medium text-white ring-1 ring-white/30 hover:bg-white/20">Categories ({{ $stats['categories'] }})</a>
    </div>
</section>

<section class="mb-10">
    <div class="mb-4 flex items-end justify-between">
        <h2 class="text-xl font-semibold text-slate-900">Latest articles</h2>
        <a href="{{ url('/articles') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-900">All articles &rarr;</a>
    </div>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach($latestArticles as $article)
            @include('partials.article-card', ['article' => $article])
        @endforeach
    </div>
</section>

<section>
    <div class="mb-4 flex items-end justify-between">
        <h2 class="text-xl font-semibold text-slate-900">Browse categories</h2>
        <a href="{{ url('/categories') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-900">All categories &rarr;</a>
    </div>
    <div class="flex flex-wrap gap-2">
        @foreach($topCategories as $category)
            <a href="{{ url('/categories/'.$category->slug) }}"
               class="rounded-full border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700 hover:border-emerald-300 hover:bg-emerald-50">
                {{ $category->name }} <span class="text-slate-400">({{ $category->articles_count }})</span>
            </a>
        @endforeach
    </div>
</section>
@endsection
