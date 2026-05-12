@extends('layouts.app')
@section('title', $author->name)

@php
    use App\Support\Highlight;
    $q = request('q');
@endphp

@section('content')
@if($q)
    <div class="mb-4 flex items-center justify-between rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">
        <span>Highlighting matches for <strong>"{{ $q }}"</strong></span>
        <a href="{{ url('/authors/'.$author->id) }}" class="text-amber-800 underline hover:text-amber-950">clear</a>
    </div>
@endif

<header class="mb-8 flex items-start gap-4 rounded-2xl bg-white p-6 ring-1 ring-slate-200">
    <span class="inline-flex h-16 w-16 items-center justify-center rounded-full bg-emerald-100 text-xl font-semibold text-emerald-700">
        {{ collect(explode(' ', $author->name))->map(fn($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}
    </span>
    <div class="min-w-0">
        <h1 class="text-2xl font-semibold text-slate-900">{!! Highlight::apply($author->name) !!}</h1>
        <p class="text-sm text-slate-500">{!! Highlight::apply($author->email) !!}</p>
        @if($author->bio)
            <p class="mt-3 max-w-2xl text-sm text-slate-700">{!! Highlight::apply($author->bio) !!}</p>
        @endif
    </div>
</header>

<h2 class="mb-4 text-lg font-semibold text-slate-900">Articles by {{ $author->name }} ({{ $articles->total() }})</h2>
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach($articles as $article)
        @include('partials.article-card', ['article' => $article])
    @endforeach
</div>
<div class="mt-8">{{ $articles->links() }}</div>
@endsection
