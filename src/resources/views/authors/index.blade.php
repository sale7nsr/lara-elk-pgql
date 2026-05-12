@extends('layouts.app')
@section('title', 'Authors')

@section('content')
<div class="mb-6 flex items-end justify-between">
    <h1 class="text-2xl font-semibold text-slate-900">Authors</h1>
    <a href="{{ url('/search?types=authors') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-900">Search authors &rarr;</a>
</div>

<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @foreach($authors as $author)
        <a href="{{ url('/authors/'.$author->id) }}"
           class="flex items-center gap-3 rounded-lg border border-slate-200 bg-white p-4 hover:border-emerald-200 hover:shadow-sm">
            <span class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-slate-200 font-medium text-slate-700">
                {{ collect(explode(' ', $author->name))->map(fn($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}
            </span>
            <div class="min-w-0">
                <p class="truncate font-medium text-slate-900">{{ $author->name }}</p>
                <p class="truncate text-xs text-slate-500">{{ $author->articles_count }} {{ Str::plural('article', $author->articles_count) }}</p>
            </div>
        </a>
    @endforeach
</div>

<div class="mt-8">{{ $authors->links() }}</div>
@endsection
