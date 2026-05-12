@extends('layouts.app')
@section('title', $category->name)

@php
    use App\Support\Highlight;
    $q = request('q');
@endphp

@section('content')
@if($q)
    <div class="mb-4 flex items-center justify-between rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">
        <span>Highlighting matches for <strong>"{{ $q }}"</strong></span>
        <a href="{{ url('/categories/'.$category->slug) }}" class="text-amber-800 underline hover:text-amber-950">clear</a>
    </div>
@endif

<header class="mb-8 rounded-2xl bg-white p-6 ring-1 ring-slate-200">
    <p class="text-xs font-medium uppercase tracking-wider text-emerald-600">Category</p>
    <h1 class="mt-1 text-2xl font-semibold text-slate-900">{!! Highlight::apply($category->name) !!}</h1>
    @if($category->description)
        <p class="mt-2 max-w-2xl text-sm text-slate-700">{!! Highlight::apply($category->description) !!}</p>
    @endif
</header>

<h2 class="mb-4 text-lg font-semibold text-slate-900">Articles in {{ $category->name }} ({{ $articles->total() }})</h2>
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach($articles as $article)
        @include('partials.article-card', ['article' => $article])
    @endforeach
</div>
<div class="mt-8">{{ $articles->links() }}</div>
@endsection
