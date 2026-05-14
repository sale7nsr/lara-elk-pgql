@extends('layouts.app')
@section('title', 'Search')

@section('content')
<div x-data="searchPage(@js(request('q', '')), @js(request('types', '')), @js($idleStats))" x-init="run()" class="space-y-6">

    <header class="rounded-2xl bg-white p-6 ring-1 ring-slate-200">
        <h1 class="text-xl font-semibold text-slate-900">Search</h1>
        <div class="mt-4">
            <input type="search" x-model.debounce.250ms="q" @input="run()" @keydown.enter.prevent="run()"
                   class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200"
                   placeholder="Search across all content…">
        </div>

        {{-- Stats / filter tiles. While searching: top number = on this page, sub = total matches.
             Idle: top number = total in corpus. Click a tile to filter to that type. --}}
        <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
            <template x-for="t in allTypes" :key="t">
                <button type="button" @click="toggleType(t); run()"
                        :class="tileClass(t)"
                        class="group flex flex-col items-start rounded-lg border px-3 py-2 text-left transition focus:outline-none focus:ring-2 focus:ring-emerald-200">
                    <div class="flex w-full items-center justify-between">
                        <span class="text-[10px] font-medium uppercase tracking-wider opacity-70" x-text="t"></span>
                        <span x-show="types.includes(t)" class="text-[10px] font-medium text-emerald-700">FILTER ON</span>
                    </div>

                    {{-- Idle: just the corpus total. --}}
                    <template x-if="q.length === 0">
                        <div class="mt-1">
                            <span class="text-2xl font-semibold tabular-nums" x-text="formatCount(idleStats[t] ?? 0)"></span>
                            <span class="ml-1 text-[11px] opacity-70">in corpus</span>
                        </div>
                    </template>

                    {{-- Active: page count on top, total matches underneath. --}}
                    <template x-if="q.length > 0">
                        <div class="mt-1">
                            <div class="flex items-baseline gap-1.5">
                                <span class="text-2xl font-semibold tabular-nums" x-text="formatCount(pageCounts[t] ?? 0)"></span>
                                <span class="text-xs opacity-60">on page</span>
                            </div>
                            <div class="mt-0.5 text-[11px] opacity-70">
                                <span class="tabular-nums" x-text="formatCount(breakdown[t] ?? 0)"></span> matching in corpus
                            </div>
                        </div>
                    </template>
                </button>
            </template>
        </div>

        {{-- Summary line --}}
        <div class="mt-4 flex flex-wrap items-center gap-3 text-xs text-slate-500">
            <template x-if="q.length === 0">
                <span>Browse <strong x-text="totalCorpus"></strong> items across <strong>4 types</strong>. Toggle a tile to pre-filter, then start typing.</span>
            </template>
            <template x-if="q.length > 0">
                <span>
                    <strong x-text="total"></strong> result<span x-show="total !== 1">s</span> for
                    "<span class="font-mono text-slate-700" x-text="q"></span>"
                    in <strong x-text="took_ms"></strong> ms
                    <span x-show="types.length > 0" class="text-slate-400">
                        · filtered to <span x-text="types.join(', ')"></span>
                        <button @click="types = []; run()" class="ml-1 text-emerald-700 hover:underline">clear</button>
                    </span>
                </span>
            </template>
        </div>
    </header>

    <template x-if="q.length === 0">
        <div class="rounded-2xl bg-white p-10 text-center text-slate-500 ring-1 ring-slate-200">
            Enter a query above to search.
        </div>
    </template>

    <template x-if="q.length > 0 && !loading && hits.length === 0">
        <div class="rounded-2xl bg-white p-10 text-center text-slate-500 ring-1 ring-slate-200">
            No results for "<span class="font-medium" x-text="q"></span>".
        </div>
    </template>

    <div class="flex items-center justify-between text-xs text-slate-500" x-show="hits.length > 0">
        <span>
            Showing <strong x-text="hits.length"></strong> of <strong x-text="total"></strong> on this page
            <span x-show="pageBreakdownLabel.length > 0">· <span x-text="pageBreakdownLabel"></span></span>
        </span>
        <span x-show="hits.length < total" class="text-slate-400">
            Tip: toggle a single tile to drill into one type
        </span>
    </div>

    <div class="space-y-3" x-show="hits.length > 0">
        <template x-for="hit in hits" :key="hit.index + '-' + hit.id">
            <a :href="hitUrl(hit)" class="block rounded-lg border border-slate-200 bg-white p-4 hover:border-emerald-200 hover:shadow-sm">
                <div class="mb-1 flex items-center gap-2 text-xs">
                    <span class="rounded-full bg-slate-100 px-2 py-0.5 font-medium uppercase tracking-wider text-slate-600" x-text="hit.type"></span>
                    <span class="text-slate-400">score <span x-text="hit.score?.toFixed(2)"></span></span>
                </div>
                <p class="text-base font-semibold text-slate-900" x-html="hitTitle(hit)"></p>
                <p class="mt-1 text-sm text-slate-600" x-html="hitSnippet(hit)"></p>
            </a>
        </template>
    </div>
</div>

<script>
function searchPage(initialQ, initialTypes, idleStats) {
    return {
        q: initialQ,
        allTypes: ['articles', 'authors', 'categories', 'comments'],
        types: initialTypes ? initialTypes.split(',').filter(Boolean) : [],
        idleStats: idleStats,
        breakdown: {},
        hits: [],
        total: 0,
        took_ms: 0,
        loading: false,
        controller: null,

        get totalCorpus() {
            return Object.values(this.idleStats).reduce((a, b) => a + (b || 0), 0);
        },
        // Per-type counts on the current visible page (vs `breakdown` = corpus-wide).
        get pageCounts() {
            const counts = Object.fromEntries(this.allTypes.map(t => [t, 0]));
            for (const h of this.hits) counts[h.type] = (counts[h.type] || 0) + 1;
            return counts;
        },
        get pageBreakdownLabel() {
            return Object.entries(this.pageCounts)
                .filter(([, n]) => n > 0)
                .sort((a, b) => b[1] - a[1])
                .map(([t, n]) => `${n} ${t}`)
                .join(' · ');
        },
        formatCount(n) {
            return new Intl.NumberFormat().format(n);
        },
        tileClass(t) {
            const isActive = this.types.includes(t);
            if (isActive) {
                return 'border-emerald-500 bg-emerald-50 text-emerald-900 shadow-sm';
            }
            if (this.q.length === 0) {
                return 'border-slate-200 bg-white text-slate-700 hover:border-emerald-300';
            }
            const corpus = this.breakdown[t] ?? 0;
            const onPage = this.pageCounts[t] ?? 0;
            if (corpus === 0) {
                return 'border-slate-200 bg-slate-50 text-slate-400';
            }
            if (onPage === 0) {
                // Has matches but none in current page — invite the user to drill in.
                return 'border-amber-200 bg-amber-50/50 text-slate-700 hover:border-emerald-300';
            }
            return 'border-slate-200 bg-white text-slate-700 hover:border-emerald-300';
        },

        toggleType(t) {
            const i = this.types.indexOf(t);
            if (i >= 0) this.types.splice(i, 1);
            else this.types.push(t);
        },
        async run() {
            if (!this.q || this.q.trim().length === 0) {
                this.hits = []; this.total = 0; this.took_ms = 0; this.breakdown = {};
                history.replaceState(null, '', '/search');
                return;
            }
            if (this.controller) this.controller.abort();
            this.controller = new AbortController();
            this.loading = true;
            const params = new URLSearchParams({ q: this.q, size: '30' });
            if (this.types.length > 0) params.set('types', this.types.join(','));
            try {
                const r = await fetch('/api/search?' + params.toString(), { signal: this.controller.signal });
                const j = await r.json();
                const u = window.unpackSearchResults(j);
                this.hits      = u.hits;
                this.total     = u.total;
                this.took_ms   = j.took_ms || u.took_ms || 0;
                this.breakdown = u.breakdown;
                history.replaceState(null, '', '/search?' + params.toString());
            } catch (e) { /* aborted */ }
            finally { this.loading = false; }
        },
        hitUrl(hit) {
            const s = hit.source || {};
            const q = encodeURIComponent(this.q || '');
            const qs = q ? `?q=${q}` : '';
            if (hit.type === 'articles')   return `/articles/${s.slug || hit.id}${qs}`;
            if (hit.type === 'authors')    return `/authors/${hit.id}${qs}`;
            if (hit.type === 'categories') return `/categories/${s.slug || hit.id}${qs}`;
            if (hit.type === 'comments') {
                const params = new URLSearchParams();
                if (this.q) params.set('q', this.q);
                params.set('comment', hit.id);
                return `/articles/${s.article_slug || s.article_id}?${params.toString()}#comment-${hit.id}`;
            }
            return '#';
        },
        hitTitle(hit) {
            const hl = hit.highlight || {};
            if (hl.title?.[0])       return hl.title[0];
            if (hl.name?.[0])        return hl.name[0];
            if (hl.author_name?.[0]) return hl.author_name[0];
            const s = hit.source || {};
            return this.escape(s.title || s.name || s.author_name || `(${hit.type} #${hit.id})`);
        },
        hitSnippet(hit) {
            const hl = hit.highlight || {};
            const order = ['excerpt', 'body', 'description', 'bio', 'article_title'];
            for (const k of order) if (hl[k]?.[0]) return hl[k][0];
            const s = hit.source || {};
            return this.escape((s.excerpt || s.description || s.bio || s.body || '').slice(0, 200));
        },
        escape(s) {
            return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        },
    };
}
</script>
@endsection
