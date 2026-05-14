<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Laravel + ELK')</title>
    <script src="https://cdn.tailwindcss.com?plugins=typography"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <style>
        [x-cloak] { display: none !important; }
        body { font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        mark {
            background-color: rgb(254 240 138);
            color: rgb(120 53 15);
            padding: 0 2px;
            border-radius: 2px;
            font-weight: 600;
        }
    </style>
</head>
<body class="h-full bg-slate-50 text-slate-900 antialiased">

<header class="sticky top-0 z-30 border-b border-slate-200 bg-white/80 backdrop-blur">
    <div class="mx-auto flex max-w-6xl items-center gap-6 px-4 py-3">
        <a href="{{ url('/') }}" class="flex items-center gap-2 font-semibold text-slate-900">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-md bg-emerald-500 text-white">L</span>
            <span class="hidden sm:inline">laravel + elk</span>
        </a>

        <nav class="hidden gap-5 text-sm text-slate-600 md:flex">
            <a href="{{ url('/articles') }}" class="hover:text-slate-900 {{ request()->is('articles*') ? 'text-slate-900 font-medium' : '' }}">Articles</a>
            <a href="{{ url('/authors') }}" class="hover:text-slate-900 {{ request()->is('authors*') ? 'text-slate-900 font-medium' : '' }}">Authors</a>
            <a href="{{ url('/categories') }}" class="hover:text-slate-900 {{ request()->is('categories*') ? 'text-slate-900 font-medium' : '' }}">Categories</a>
        </nav>

        <div class="ml-auto w-full max-w-sm" x-data="globalSearch()" @click.outside="open = false">
            <div class="relative">
                <input
                    type="search"
                    x-model.debounce.300ms="q"
                    @focus="open = true"
                    @keydown.enter.prevent="goToSearchPage()"
                    @keydown.escape="open = false"
                    @input="open = true; fetchResults()"
                    placeholder="Search articles, authors, categories…"
                    class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 pl-9 text-sm shadow-sm placeholder:text-slate-400 focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-200"
                >
                <svg class="pointer-events-none absolute left-2.5 top-2.5 h-4 w-4 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.3-4.3M11 19a8 8 0 1 1 0-16 8 8 0 0 1 0 16Z"/></svg>

                <div x-show="open && q.length > 0" x-cloak x-transition.opacity
                     class="absolute left-0 right-0 mt-1 max-h-[28rem] overflow-y-auto rounded-md border border-slate-200 bg-white shadow-lg">
                    <template x-if="loading">
                        <div class="p-3 text-sm text-slate-500">Searching…</div>
                    </template>
                    <template x-if="!loading && hits.length === 0">
                        <div class="p-3 text-sm text-slate-500">No results.</div>
                    </template>
                    <template x-for="hit in hits" :key="hit.index + '-' + hit.id">
                        <a :href="hitUrl(hit)" class="flex flex-col gap-0.5 border-b border-slate-100 px-3 py-2 last:border-0 hover:bg-slate-50">
                            <span class="text-[10px] uppercase tracking-wider text-emerald-600" x-text="hit.type"></span>
                            <span class="text-sm font-medium text-slate-900" x-html="hitTitle(hit)"></span>
                            <span class="line-clamp-1 text-xs text-slate-500" x-html="hitSnippet(hit)"></span>
                        </a>
                    </template>
                    <a :href="searchPageUrl()" x-show="hits.length > 0"
                       class="block border-t border-slate-200 bg-slate-50 px-3 py-2 text-center text-xs font-medium text-emerald-700 hover:bg-slate-100">
                        See all results &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>
</header>

<main class="mx-auto max-w-6xl px-4 py-8">
    @yield('content')
</main>

<footer class="mx-auto max-w-6xl px-4 py-10 text-xs text-slate-500">
    Laravel {{ app()->version() }} · Postgres · Elasticsearch · Logstash · Kibana
</footer>

<script>
    // Adapts the Meilisearch-style `{ results: [{ indexUid, hits: [{_formatted, _rankingScore}], limit, offset, estimatedTotalHits }] }`
    // response into a flat list the existing UI code expects: hits with
    // {type, id, index, score, source, highlight}, plus total/breakdown.
    window.unpackSearchResults = function (j) {
        const results = j.results || [];
        const hits = [];
        const breakdown = {};
        let total = 0;
        for (const r of results) {
            breakdown[r.indexUid] = r.estimatedTotalHits || 0;
            total += r.estimatedTotalHits || 0;
            for (const h of (r.hits || [])) {
                const f = h._formatted || {};
                const source = {};
                const highlight = {};
                for (const k in f) {
                    const v = f[k];
                    if (typeof v === 'string' && v.indexOf('<mark>') !== -1) {
                        highlight[k] = [v];
                        source[k] = v.replace(/<\/?mark>/g, '');
                    } else {
                        source[k] = v;
                    }
                }
                hits.push({
                    type:      f._type || r.indexUid,
                    id:        f.id,
                    index:     r.indexUid,
                    score:     h._rankingScore,
                    source,
                    highlight,
                });
            }
        }
        hits.sort((a, b) => (b.score || 0) - (a.score || 0));
        return { hits, total, took_ms: j.took_ms || 0, breakdown };
    };

    function globalSearch() {
        return {
            q: '',
            open: false,
            loading: false,
            hits: [],
            controller: null,
            async fetchResults() {
                if (!this.q || this.q.length < 2) { this.hits = []; return; }
                if (this.controller) this.controller.abort();
                this.controller = new AbortController();
                this.loading = true;
                try {
                    const r = await fetch(`/api/search?q=${encodeURIComponent(this.q)}&size=8`, { signal: this.controller.signal });
                    const j = await r.json();
                    this.hits = window.unpackSearchResults(j).hits;
                } catch (e) { /* aborted or network */ }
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
                if (hl.title?.[0])         return hl.title[0];
                if (hl.name?.[0])          return hl.name[0];
                if (hl.author_name?.[0])   return hl.author_name[0];
                const s = hit.source || {};
                return this.escape(s.title || s.name || s.author_name || `(${hit.type} #${hit.id})`);
            },
            hitSnippet(hit) {
                const hl = hit.highlight || {};
                const order = ['excerpt', 'body', 'description', 'bio'];
                for (const k of order) if (hl[k]?.[0]) return hl[k][0];
                const s = hit.source || {};
                return this.escape((s.excerpt || s.description || s.bio || s.body || '').slice(0, 140));
            },
            escape(s) {
                return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
            },
            searchPageUrl() {
                return `/search?q=${encodeURIComponent(this.q)}`;
            },
            goToSearchPage() {
                if (this.q.trim().length > 0) window.location.href = this.searchPageUrl();
            },
        };
    }
</script>

</body>
</html>
