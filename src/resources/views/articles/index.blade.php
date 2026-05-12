@extends('layouts.app')
@section('title', 'Articles')

@section('content')
<div class="mb-6 flex items-end justify-between">
    <div>
        <h1 class="text-2xl font-semibold text-slate-900">Articles</h1>
        <p class="text-sm text-slate-500">{{ $articles->total() }} total</p>
    </div>
    <a href="{{ url('/search?types=articles') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-900">Search articles &rarr;</a>
</div>

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach($articles as $article)
        @include('partials.article-card', ['article' => $article])
    @endforeach
</div>

<div class="mt-8">
    {{ $articles->links() }}
</div>
@endsection
