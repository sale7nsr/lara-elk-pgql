# Changelog

All notable changes to this project. Dates reflect when each chunk of work
landed in the working tree. Order within a date roughly follows the order of
edits.

Format loosely follows [Keep a Changelog](https://keepachangelog.com/),
grouped by **Added / Changed / Fixed / Removed**.

---

## 2026-05-12 — config consolidation refactor

### Added
- `src/config/search.php` — single source of truth for everything search-
  related:
  - `connection.hosts`, `connection.retries`
  - `prefix` (alias prefix; default `app`)
  - `sync` (observer kill switch)
  - `index_settings` (shards, replicas, analyzer)
  - `base_mapping` (`id`, `_type`, `created_at`, `updated_at` — applied to
    every doc)
  - `models.<slug>` registry per searchable type: `class`, `with` (eager-
    load relations), `search_fields` (multi_match boost list), `mapping`
    (ES field mapping merged onto base_mapping)
  - `global_search_fields` (boost list for `/api/search` across indices)
  - `highlight` (pre/post tags, encoder, fragment size, fragment count)
- `src/app/Search/Registry.php` — thin accessor over `config/search.php`.
  Exposes `types()`, `classes()`, `typeFor()`, `classFor()`, `with()`,
  `searchFields()`, `mapping()`, `alias()`, `indexSettings()`, `highlight()`,
  `globalSearchFields()`, `syncEnabled()`, `prefix()`, `isSearchable()`.
  Caches a class→type reverse map at construction.

### Changed
- `App\Search\Indexer` now takes `Registry` in its constructor instead of an
  index prefix string. `mappingFor()` is gone — mappings come from
  `Registry::mapping($type)`. `createIndex()` reads settings from
  `Registry::indexSettings()`. `reindexWithSwap()` now takes a `$type` slug
  rather than a model class.
- `App\Search\SearchService` lost its `TYPES` constant and `fieldsFor()`
  method. Per-type and global searches resolve everything (alias, fields,
  highlight, breakdown buckets) through `Registry`. Per-type entry point
  renamed `searchModel()` → `searchByType($type, ...)`.
- `App\Observers\SearchableObserver` checks `Registry::syncEnabled()` +
  `Registry::isSearchable()` instead of reading config directly.
- `App\Providers\SearchServiceProvider` binds `Registry` as a singleton;
  observer registration loops over `Registry::classes()` instead of a
  hardcoded list of model classes.
- `App\Console\Commands\SearchReindex` lost its `MAP` constant. It walks
  `Registry::types()`, pulling class + eager-loads from the registry.
- `App\Http\Controllers\SearchController` validates `{type}` against
  `Registry::types()`. The idle-stats payload (`page()`) is a single
  `collect()->mapWithKeys` over Registry, not a hardcoded 4-call block.
- `App\Search\Searchable` interface is now a single method,
  `toSearchArray(): array`. Models no longer carry their own type slug —
  Registry resolves it. Removed `searchIndex()` from `Article`, `Author`,
  `Category`, `Comment`.

### Removed
- `src/config/elasticsearch.php` — merged into `config/search.php`.
- `Searchable::searchIndex()` and its four implementations.

### Why
Adding a new searchable model used to be a 7-step change touching five files
(model + mapping + service TYPES + reindex MAP + provider observer list).
Now it's two: add one entry in `config/search.php` and implement
`toSearchArray()` on the model. Single config file = single review surface
for every search behavior.

---

## 2026-05-11 — scaling enhancements (queued + versioned + alias-swap)

### Added
- `src/app/Jobs/SyncSearchIndex.php` — single queued job class with two
  actions, `index` and `delete`. Re-fetches the model on handle so the
  freshest DB state always wins. Falls back to delete-by-id if the model
  was removed between dispatch and handle. `tries=5`, `backoff=5`,
  queue=`search`.
- `Indexer::deleteById($modelClass, $id)` for the queued path which may
  have to delete an ES doc whose Eloquent row is already gone.
- `Indexer::reindexWithSwap($modelClass, $loader)` — zero-downtime alias-
  based reindex. Creates `{alias}-v{YYYYMMDDHHMMSS}-{rand}`, hands it to
  the loader, refreshes, atomically swaps via `_aliases` `remove` + `add`
  actions. Handles the legacy concrete-index case (`remove_index` action
  in the same atomic call).
- `queue` service in `docker-compose.yml` — same image as `app`, runs
  `php artisan queue:work --queue=search,default --tries=5 --backoff=5
  --sleep=1 --max-time=3600`. `restart: unless-stopped`.
- `BOOTSTRAP_LARAVEL=true` env flag on the `app` container — gates the
  entrypoint's first-boot `composer create-project` so the new `queue`
  container doesn't race against `app` to bootstrap `src/`. Queue container
  waits until `composer.json` appears.
- Entrypoint sets `QUEUE_CONNECTION=database` in `src/.env` by default.

### Changed
- `Indexer::index()` and `Indexer::bulkIndex()` now send `version_type=
  external` with `version = updated_at.getPreciseTimestamp(6)`
  (microsecond resolution). ES rejects (409) any write whose version
  isn't strictly greater than the stored version — out-of-order/retried
  jobs are swallowed as soft-fail. The bulk path inspects `response.items`
  and only warn-logs non-version-conflict errors.
- `SearchableObserver` no longer calls `Indexer::index/delete` synchronously
  in the request thread. It now dispatches `SyncSearchIndex` onto the
  `search` queue.
- `SearchReindex` command uses `reindexWithSwap()` and `chunkById()` for the
  loader. Output bulletList shows alias / new index / replaced indices.

### Fixed
- Bootstrap race when `app` + `queue` containers start simultaneously.

### Why
- **Saves no longer block on ES.** ES outages become a queue backlog
  rather than user-facing failures.
- **Reindex is zero-downtime.** The alias swap is one atomic ES call;
  search keeps serving the old index until the new one is in place.
- **Late writes can't clobber newer state.** External versioning is the
  safety net for retries, parallel workers, and replay scenarios.

---

## 2026-05-10 — search UX polish + developer docs

### Added
- `README.md` — ~640-line developer guide covering: stack overview ASCII
  diagram, prerequisites, quick start, service ports, project layout,
  domain model, search architecture (index naming, sync model, adding a
  new searchable model, reindexing, per-model vs global, the chip-count
  problem, highlighting), logging into ELK, frontend, HTTP endpoints,
  common workflows, configuration, troubleshooting, notable design
  decisions.
- Two-line stat tile layout on `/search`: "**N** on page" (large) /
  "M matching in corpus" (small). Idle state shows the corpus total only.
- "FILTER ON" pill on selected tiles. Amber border for tiles that have
  matches in corpus but zero on the current page (nudges drill-in).
- Page-breakdown line under the results: `Showing N of T on this page ·
  X comments · Y articles · Tip: toggle a single tile to drill into one type`.

### Changed
- `SearchService::globalSearch()` was using `post_filter` for type
  filtering, which ranks across ALL types first, then drops non-matching.
  Replaced with a `bool { must: multi_match, filter: terms _type }`
  query so the top-N hits are ranked **within** selected types.
- The per-type chip counts now come from a `global` aggregation that
  escapes the query context and re-applies just the `multi_match`:
  `aggregations.all_types.matching.by_type.buckets`. Chip counts always
  reflect the full match set regardless of which type filters are toggled.

### Fixed
- "Articles 42 matches" chip vs. only 7 visible on the page — was a
  consequence of `post_filter` semantics. Now: clicking the articles tile
  alone yields a full page of 30 articles. For multi-type filters where
  one type genuinely outscores another (e.g., comments outscoring
  articles), the per-page split is now shown explicitly under the results
  line so the math is transparent.

---

## 2026-05-07 — initial build (single working session)

### Added — Docker scaffolding
- `docker-compose.yml` with six services: `app` (PHP-FPM 8.3), `nginx`
  (1.27-alpine), `postgres` (16-alpine), `elasticsearch` (8.13.4 single-
  node), `logstash` (8.13.4), `kibana` (8.13.4). ES has memlock and
  512MB heap.
- `docker/php/Dockerfile` — alpine PHP 8.3-fpm with `pdo_pgsql`, `pgsql`,
  `mbstring`, `intl`, `zip`, `bcmath`, `opcache`, `sockets` + composer 2.
- `docker/php/entrypoint.sh` — bootstraps `src/` via
  `composer create-project laravel/laravel` on first boot, writes DB +
  Logstash env defaults into `.env`, runs `php artisan key:generate`.
- `docker/nginx/default.conf` — serves `src/public`, fastcgi → `app:9000`.
- `docker/logstash/config/logstash.yml`, `docker/logstash/pipeline/
  logstash.conf` — TCP/UDP inputs on 5000 with `json_lines/json` codecs,
  Beats input on 5044, output to `laravel-logs-YYYY.MM.dd` index.
- Root `.env` and `.gitignore`.

### Added — domain model
- Migrations for `categories`, `authors`, `articles`, `comments`:
  - `categories`: name, slug (unique), description
  - `authors`: name, email (unique), bio
  - `articles`: author_id, category_id, title, slug (unique), excerpt,
    body, published_at (indexed)
  - `comments`: article_id, author_name, author_email, body
  - All FKs cascade on delete
- Eloquent models with relationships (`Article belongsTo Author/Category`,
  `Article hasMany Comments`).
- Factories for all four entities.
- Updated `DatabaseSeeder` produces 60 articles, 75 authors, 68
  categories, 177 comments (the 75/68 vs 15/8 inflation is from
  `Author::factory()` / `Category::factory()` defaults firing during
  `Article::factory()->make()` — cosmetic).

### Added — search infrastructure
- `App\Search\Searchable` interface (original form, with `searchIndex()`).
- `App\Search\Indexer` — index, delete, bulkIndex, recreateIndex with
  explicit mappings per model.
- `App\Search\SearchService` — `searchModel()` (per-type) and
  `globalSearch()` (cross-index).
- `App\Observers\SearchableObserver` — observed on save/delete events.
- `App\Console\Commands\SearchReindex` — `php artisan search:reindex
  [--model=...]`.
- `App\Providers\SearchServiceProvider` — singletons for ES `Client`,
  `Indexer`, observer registration; added to `bootstrap/providers.php`.
- `App\Http\Controllers\SearchController` with `global()` (`/api/search`)
  and `model()` (`/api/search/{type}`).
- `config/elasticsearch.php` — hosts, index prefix, sync flag.

### Added — frontend
- `resources/views/layouts/app.blade.php` — Tailwind CDN + Alpine.js CDN
  via `<script>`, sticky header, global live-search dropdown
  (`x-data="globalSearch()"`, 300ms debounce, `/api/search` calls).
- `resources/views/home.blade.php` — hero card, latest articles, top
  categories.
- `resources/views/articles/{index,show}.blade.php`,
  `authors/{index,show}.blade.php`,
  `categories/{index,show}.blade.php`.
- `resources/views/search.blade.php` — Alpine-only search page.
- `resources/views/partials/article-card.blade.php` — reused on home,
  articles index, author show, category show.
- Controllers: `HomeController`, `ArticleController`, `AuthorController`,
  `CategoryController`.

### Added — server-side highlight on destination pages
- `App\Support\Highlight::apply($text, ?$query)` — escapes, splits
  query on whitespace, drops single-char terms, wraps matches in
  `<mark>`, returns safe HTML. Falls back to `request('q')` when
  `$query` is null.
- Article show, author show, category show, and the article-card
  partial all pass relevant fields through `Highlight::apply()`. Card
  links forward `?q=` so highlights persist across navigation.
- Amber "Highlighting matches for '...' — clear" banner on highlighted
  pages.
- `<mark>` styling added to the layout's `<style>` block — amber
  background, brown text, rounded, semibold.

### Added — comment pagination + deep-link from search
- `ArticleController::show()` paginates comments at 20/page,
  `->withQueryString()` so paginator links preserve `q` and `comment`.
- New `?comment={id}` query param — controller calls `WHERE id > ?
  COUNT` and computes which page contains it.
- Article show renders `id="comment-{id}"` on each comment; inline
  smooth-scroll script when `?q` is present.

### Added — search page stats panel
- `SearchController::page()` injects an `idleStats` array (one count
  per type) into the search view.
- ES `terms` aggregation on `_type` powers the per-type breakdown for
  the chips when a query is active.
- Stat tiles double as type filters — click toggles the filter.
- Summary line: `N results for "Q" in T ms · filtered to ...`.

### Changed
- Compose: Logstash's host-side TCP/UDP remapped from 5000 → **5001**
  (macOS Control Center / AirPlay Receiver listens on 5000).
- `composer require elasticsearch/elasticsearch ^8.16` (pinned from
  v9.4 which used `compatible-with=9` Accept headers rejected by ES
  8.13.4).
- `config/logging.php` — added a `logstash` Monolog channel using
  `SocketHandler` + `JsonFormatter` over `tcp://logstash:5000`.
  `LOG_STACK=single,logstash`.
- ES highlight tags switched from default `<em>` to `<mark>`, with
  `encoder: html` so source text is escape-safe under `x-html`,
  `fragment_size=160`, `number_of_fragments=2`.

### Fixed
- Stale containers from a prior project (`elasticsearch`, `kibana` —
  exited two years ago) blocked startup with `Conflict. The container
  name "/elasticsearch" is already in use`. Removed.
- Comment search hits linked to `/articles/{article_id}` and returned
  404 because the route is bound by slug. Added `article_slug` to
  `Comment::toSearchArray()` and to the comments mapping, frontend
  JS prefers `s.article_slug || s.article_id`. Reran
  `search:reindex --model=comments`.

### Other
- Article #16 (`non-sed-eum-qui-assumenda-possimus-explicabo-iusto-eum
  -613473`) gained 100 comments via the factory for pagination testing
  (4 → 104).

---

## File layout reference

| Path | Purpose | First appeared |
|---|---|---|
| `docker-compose.yml` | Stack definition | 2026-05-07 |
| `docker/php/Dockerfile` | App image | 2026-05-07 |
| `docker/php/entrypoint.sh` | First-boot bootstrap + env wiring | 2026-05-07 |
| `docker/php/php.ini` | PHP runtime config | 2026-05-07 |
| `docker/nginx/default.conf` | nginx vhost | 2026-05-07 |
| `docker/logstash/config/logstash.yml` | Logstash config | 2026-05-07 |
| `docker/logstash/pipeline/logstash.conf` | Log pipeline | 2026-05-07 |
| `src/app/Search/Searchable.php` | Interface | 2026-05-07 |
| `src/app/Search/Indexer.php` | ES write API | 2026-05-07 |
| `src/app/Search/SearchService.php` | Search API | 2026-05-07 |
| `src/app/Search/Registry.php` | Config accessor | 2026-05-12 |
| `src/app/Jobs/SyncSearchIndex.php` | Queued indexing | 2026-05-11 |
| `src/app/Observers/SearchableObserver.php` | Auto-index hook | 2026-05-07 |
| `src/app/Providers/SearchServiceProvider.php` | DI wiring | 2026-05-07 |
| `src/app/Console/Commands/SearchReindex.php` | Reindex command | 2026-05-07 |
| `src/app/Support/Highlight.php` | Server-side `<mark>` | 2026-05-07 |
| `src/app/Models/Article.php` | + Author, Category, Comment | 2026-05-07 |
| `src/app/Http/Controllers/{Search,Article,Author,Category,Home}Controller.php` | HTTP layer | 2026-05-07 |
| `src/config/search.php` | Search config (single source of truth) | 2026-05-12 |
| `src/config/logging.php` | Logstash channel | 2026-05-07 |
| `src/resources/views/**.blade.php` | Frontend | 2026-05-07 |
| `README.md` | Developer guide | 2026-05-10 |
| `CHANGELOG.md` | This file | 2026-05-12 |
