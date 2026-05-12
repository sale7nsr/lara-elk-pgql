@extends('layouts.app')
@section('title', 'Categories')

@section('content')
<div class="mb-6 flex items-end justify-between">
    <h1 class="text-2xl font-semibold text-slate-900">Categories</h1>
    <a href="{{ url('/search?types=categories') }}" class="text-sm font-medium text-emerald-700 hover:text-emerald-900">Search categories &rarr;</a>
</div>

<div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @foreach($categories as $category)
        <a href="{{ url('/categories/'.$category->slug) }}"
           class="rounded-lg border border-slate-200 bg-white p-4 hover:border-emerald-200 hover:shadow-sm">
            <div class="flex items-center justify-between">
                <p class="font-medium text-slate-900">{{ $category->name }}</p>
                <span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">{{ $category->articles_count }}</span>
            </div>
            @if($category->description)
                <p class="mt-2 line-clamp-2 text-xs text-slate-500">{{ $category->description }}</p>
            @endif
        </a>
    @endforeach
</div>

<div class="mt-8">{{ $categories->links() }}</div>
@endsection
