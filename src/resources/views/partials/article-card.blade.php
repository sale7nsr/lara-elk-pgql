@props(['article'])

@php($q = request('q'))

<article class="group rounded-lg border border-slate-200 bg-white p-5 shadow-sm transition hover:border-emerald-200 hover:shadow-md">
    <div class="mb-2 flex items-center gap-2 text-xs">
        @if($article->category)
            <a href="{{ url('/categories/'.$article->category->slug) }}{{ $q ? '?q='.urlencode($q) : '' }}"
               class="rounded-full bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700 hover:bg-emerald-100">
                {{ $article->category->name }}
            </a>
        @endif
        @if($article->published_at)
            <span class="text-slate-400">{{ $article->published_at->format('M j, Y') }}</span>
        @endif
    </div>
    <h3 class="text-lg font-semibold leading-snug text-slate-900 group-hover:text-emerald-700">
        <a href="{{ url('/articles/'.$article->slug) }}{{ $q ? '?q='.urlencode($q) : '' }}">
            {!! \App\Support\Highlight::apply($article->title) !!}
        </a>
    </h3>
    @if($article->excerpt)
        <p class="mt-2 line-clamp-3 text-sm text-slate-600">{!! \App\Support\Highlight::apply($article->excerpt) !!}</p>
    @endif
    <div class="mt-4 flex items-center gap-2 text-xs text-slate-500">
        @if($article->author)
            <a href="{{ url('/authors/'.$article->author->id) }}{{ $q ? '?q='.urlencode($q) : '' }}" class="hover:text-emerald-700">
                by <span class="font-medium text-slate-700">{!! \App\Support\Highlight::apply($article->author->name) !!}</span>
            </a>
        @endif
        <span class="text-slate-300">•</span>
        <span>{{ $article->comments_count ?? $article->comments()->count() }} comments</span>
    </div>
</article>
