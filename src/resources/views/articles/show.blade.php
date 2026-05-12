@extends('layouts.app')
@section('title', $article->title)

@php
    use App\Support\Highlight;
    $q = request('q');
@endphp

@section('content')
@if($q)
    <div class="mb-4 flex items-center justify-between rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900">
        <span>Highlighting matches for <strong>"{{ $q }}"</strong></span>
        <a href="{{ url('/articles/'.$article->slug) }}" class="text-amber-800 underline hover:text-amber-950">clear</a>
    </div>
@endif

<article class="rounded-2xl bg-white p-8 shadow-sm ring-1 ring-slate-200">
    <div class="mb-3 flex items-center gap-2 text-sm">
        @if($article->category)
            <a href="{{ url('/categories/'.$article->category->slug) }}{{ $q ? '?q='.urlencode($q) : '' }}"
               class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-medium text-emerald-700 hover:bg-emerald-100">
                {{ $article->category->name }}
            </a>
        @endif
        @if($article->published_at)
            <span class="text-slate-400">{{ $article->published_at->format('F j, Y') }}</span>
        @endif
    </div>

    <h1 class="text-3xl font-bold leading-tight text-slate-900">
        {!! Highlight::apply($article->title) !!}
    </h1>

    @if($article->author)
        <a href="{{ url('/authors/'.$article->author->id) }}{{ $q ? '?q='.urlencode($q) : '' }}"
           class="mt-3 inline-flex items-center gap-2 text-sm text-slate-600 hover:text-emerald-700">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-slate-200 text-xs font-medium text-slate-700">
                {{ collect(explode(' ', $article->author->name))->map(fn($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}
            </span>
            <span>by <span class="font-medium text-slate-800">{!! Highlight::apply($article->author->name) !!}</span></span>
        </a>
    @endif

    @if($article->excerpt)
        <p class="mt-6 border-l-4 border-emerald-200 pl-4 text-lg italic text-slate-600">
            {!! Highlight::apply($article->excerpt) !!}
        </p>
    @endif

    <div class="prose prose-slate prose-emerald mt-6 max-w-none">
        {!! nl2br(Highlight::apply($article->body)) !!}
    </div>
</article>

<section class="mt-10">
    <div class="mb-4 flex items-baseline justify-between">
        <h2 class="text-xl font-semibold text-slate-900">Comments ({{ $comments->total() }})</h2>
        @if($comments->hasPages())
            <p class="text-xs text-slate-500">
                Showing {{ $comments->firstItem() }}–{{ $comments->lastItem() }} of {{ $comments->total() }}
            </p>
        @endif
    </div>

    <div class="space-y-4">
        @forelse($comments as $comment)
            <div id="comment-{{ $comment->id }}"
                 class="rounded-lg border border-slate-200 bg-white p-4 target:border-amber-300 target:ring-2 target:ring-amber-200">
                <div class="mb-1 flex items-center gap-2 text-sm">
                    <span class="font-medium text-slate-800">{!! Highlight::apply($comment->author_name) !!}</span>
                    <span class="text-xs text-slate-400">{{ $comment->created_at->diffForHumans() }}</span>
                </div>
                <p class="text-sm text-slate-700">{!! Highlight::apply($comment->body) !!}</p>
            </div>
        @empty
            <p class="text-sm text-slate-500">No comments yet.</p>
        @endforelse
    </div>

    @if($comments->hasPages())
        <div class="mt-6">{{ $comments->links() }}</div>
    @endif
</section>

@if($q)
<script>
    // smooth-scroll to fragment (e.g. #comment-42) once layout is ready
    if (location.hash) {
        const el = document.querySelector(location.hash);
        if (el) requestAnimationFrame(() => el.scrollIntoView({ behavior: 'smooth', block: 'center' }));
    }
</script>
@endif
@endsection
