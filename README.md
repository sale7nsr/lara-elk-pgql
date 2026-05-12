# Laravel + Postgres + ELK

A self-contained Docker Compose stack: Laravel 13 web app backed by Postgres 16,
with a single-node Elastic stack (Elasticsearch + Logstash + Kibana) used for
two distinct purposes:

1. **Application search** — articles, authors, categories and comments are
   indexed into Elasticsearch on save/delete and queried per-model or globally
   via a small in-house `SearchService`.
2. **Log aggregation** — Laravel ships its logs over a Monolog `SocketHandler`
   to Logstash, which forwards them to Elasticsearch; Kibana renders them.

The whole stack starts with `docker compose up -d --build`. There is no
local PHP/Node toolchain requirement.

---

## Contents

- [Stack overview](#stack-overview)
- [Prerequisites](#prerequisites)
- [Quick start](#quick-start)
- [Service topology and ports](#service-topology-and-ports)
- [Project layout](#project-layout)
- [Domain model](#domain-model)
- [Search architecture](#search-architecture)
  - [Index naming, sync model](#index-naming-sync-model)
  - [Adding a new searchable model](#adding-a-new-searchable-model)
  - [Reindexing](#reindexing)
  - [Per-model search](#per-model-search)
  - [Global search and the chip-count problem](#global-search-and-the-chip-count-problem)
  - [Highlighting](#highlighting)
- [Logging into ELK](#logging-into-elk)
- [Frontend](#frontend)
- [HTTP endpoints](#http-endpoints)
- [Common workflows](#common-workflows)
- [Configuration](#configuration)
- [Troubleshooting](#troubleshooting)

---

## Stack overview

```
                      ┌────────────────────┐
                      │  Browser           │
                      └─────────┬──────────┘
                                │ :8080 (HTTP)
                                ▼
        ┌────────────────────────────────────────┐
        │  nginx 1.27 (laravel_nginx)            │
        │   - serves /var/www/html/public        │
        │   - FastCGI → app:9000                 │
        └──────────────────────┬─────────────────┘
                               │
                               ▼
        ┌────────────────────────────────────────┐
        │  PHP-FPM 8.3 / Laravel 13              │
        │   - pdo_pgsql, sockets, intl, zip      │
        │   - composer 2                         │
        │   - entrypoint bootstraps src/ on      │
        │     first run                          │
        └─────┬─────────────────────────┬────────┘
              │                         │
       SQL    │                         │  JSON logs over TCP:5000
              ▼                         ▼
   ┌──────────────────┐       ┌────────────────────┐
   │ Postgres 16      │       │ Logstash 8.13.4    │
   │ (laravel/secret) │       │  - tcp/udp inputs  │
   └──────────────────┘       │  - elasticsearch   │
                              │    output          │
                              └─────────┬──────────┘
                                        │
                                        ▼
                            ┌────────────────────┐
                            │ Elasticsearch      │
                            │ 8.13.4 single-node │
                            │  - app-articles    │
                            │  - app-authors     │
                            │  - app-categories  │
                            │  - app-comments    │
                            │  - laravel-logs-*  │
                            └─────────┬──────────┘
                                      │
                                      ▼
                            ┌────────────────────┐
                            │ Kibana 8.13.4      │
                            │  :5601             │
                            └────────────────────┘
```

The app container mounts `./src` as `/var/www/html`. On first start, if
`composer.json` is missing, the entrypoint runs `composer create-project
laravel/laravel` to bootstrap a fresh Laravel project, sets `.env` defaults
that point at the in-network services (Postgres host = `postgres`, Logstash
host = `logstash`), and runs `php artisan key:generate`.

---

## Prerequisites

- Docker Desktop (or Docker Engine) — recent enough to support Compose v2 (`docker compose ...`)
- ~4 GB free RAM for Elasticsearch (it locks 512 MB)
- Free TCP ports on the host: **8080, 5432, 9200, 5044, 5001, 9600, 5601**

Why 5001 and not 5000 for Logstash? On macOS, the AirPlay Receiver listens on
5000, so this compose file remaps Logstash's host-side TCP/UDP to **5001**.
Inside the Docker network the port stays 5000, so Laravel still connects to
`logstash:5000` — no app-side change.

---

## Quick start

```bash
cd "laravel + elk "
docker compose up -d --build
```

On first boot the `app` container runs `composer install` automatically
if `vendor/` is missing (fresh clone), or `composer create-project` if
even `composer.json` is missing (truly empty `src/`). The `queue` worker
waits for `vendor/autoload.php` to appear, then starts. `.env` is generated
from `.env.example` and `APP_KEY` is filled in. Allow ~30–60s on first run.

Then seed and index sample data:

```bash
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --force
docker compose exec app php artisan search:reindex
```

Open:

- App:           http://localhost:8080
- Search page:   http://localhost:8080/search
- Kibana:        http://localhost:5601
- ES:            http://localhost:9200

---

## Service topology and ports

| Service       | Container         | Image                                       | Host port | Container port |
|---------------|-------------------|---------------------------------------------|-----------|----------------|
| app           | `laravel_app`     | built from `docker/php/Dockerfile`          | —         | 9000 (FPM)     |
| nginx         | `laravel_nginx`   | `nginx:1.27-alpine`                         | **8080**  | 80             |
| postgres      | `laravel_postgres`| `postgres:16-alpine`                        | **5432**  | 5432           |
| elasticsearch | `elasticsearch`   | `elasticsearch:8.13.4`                      | **9200**  | 9200           |
| logstash      | `logstash`        | `logstash:8.13.4`                           | **5044**, **5001** (was 5000), **9600** | 5044, 5000, 9600 |
| kibana        | `kibana`          | `kibana:8.13.4`                             | **5601**  | 5601           |

ES single-node config: `discovery.type=single-node`, `xpack.security.enabled=false`,
`ES_JAVA_OPTS=-Xms512m -Xmx512m`, `bootstrap.memory_lock=true`. **Not for
production** — security is disabled, single node, no TLS.

---

## Project layout

```
laravel + elk /
├── docker-compose.yml
├── docker/
│   ├── php/Dockerfile           # PHP 8.3-fpm + pdo_pgsql + sockets + composer
│   ├── php/entrypoint.sh        # bootstraps src/ on first run, writes .env
│   ├── php/php.ini
│   ├── nginx/default.conf       # serves src/public, fastcgi → app:9000
│   ├── logstash/config/logstash.yml
│   └── logstash/pipeline/logstash.conf
├── .env                         # compose interpolation (DB creds)
├── .gitignore
└── src/                         # Laravel application (auto-created)
    ├── app/
    │   ├── Console/Commands/SearchReindex.php
    │   ├── Http/Controllers/
    │   │   ├── ArticleController.php   # incl. comment-pagination deep-link logic
    │   │   ├── AuthorController.php
    │   │   ├── CategoryController.php
    │   │   ├── HomeController.php
    │   │   └── SearchController.php    # /api/search + /search page
    │   ├── Models/
    │   │   ├── Article.php
    │   │   ├── Author.php
    │   │   ├── Category.php
    │   │   └── Comment.php
    │   ├── Observers/SearchableObserver.php
    │   ├── Providers/SearchServiceProvider.php
    │   ├── Search/
    │   │   ├── Searchable.php          # interface every searchable model implements
    │   │   ├── Indexer.php             # index/delete/bulk + recreateIndex
    │   │   └── SearchService.php       # searchModel() + globalSearch()
    │   └── Support/Highlight.php       # server-side <mark> wrapper
    ├── config/
    │   ├── elasticsearch.php           # hosts, index_prefix, sync flag
    │   └── logging.php                 # 'logstash' channel via Monolog SocketHandler
    ├── database/
    │   ├── factories/                  # ArticleFactory, AuthorFactory, ...
    │   ├── migrations/                 # 2026_05_07_00000{1..4}_create_*_table.php
    │   └── seeders/DatabaseSeeder.php
    ├── resources/views/
    │   ├── layouts/app.blade.php       # global live-search bar
    │   ├── partials/article-card.blade.php
    │   ├── home.blade.php
    │   ├── articles/{index,show}.blade.php
    │   ├── authors/{index,show}.blade.php
    │   ├── categories/{index,show}.blade.php
    │   └── search.blade.php            # the dedicated search page + stats tiles
    └── routes/web.php                  # everything (including /api/search) is web routed
```

---

## Domain model

Four entities, all backed by Postgres and indexed in Elasticsearch:

| Table        | Notable columns                                                          | Relationships                       |
|--------------|--------------------------------------------------------------------------|--------------------------------------|
| `categories` | `name`, `slug` (unique), `description`                                   | `hasMany articles`                   |
| `authors`    | `name`, `email` (unique), `bio`                                          | `hasMany articles`                   |
| `articles`   | `author_id` FK, `category_id` FK, `title`, `slug` (unique), `excerpt`, `body`, `published_at` | `belongsTo author/category`, `hasMany comments` |
| `comments`   | `article_id` FK, `author_name`, `author_email`, `body`                   | `belongsTo article`                  |

FKs are `cascadeOnDelete`. The `published_at` column is indexed for "latest"
listings.

---

## Search architecture

The app does **not** use Laravel Scout. It uses `elasticsearch/elasticsearch`
v8.x directly through three small classes:

```
app/Search/Searchable.php  ← interface every indexable model implements
app/Search/Indexer.php     ← index / bulkIndex / delete / recreateIndex
app/Search/SearchService.php  ← searchModel() + globalSearch()
```

Plus an `App\Observers\SearchableObserver` registered in
`App\Providers\SearchServiceProvider` for every searchable model. The provider
also wires the singleton `Elastic\Elasticsearch\Client` from
`config/elasticsearch.php`.

### Index naming, sync model

- Index per model: `app-articles`, `app-authors`, `app-categories`, `app-comments`
- Prefix is `config('elasticsearch.index_prefix')`, default `app`
- `_id` in ES equals the Eloquent primary key (as a string)
- Sync: on `saved` and `deleted` model events, the `SearchableObserver` calls
  `Indexer::index($model)` / `Indexer::delete($model)`. The `elasticsearch.sync`
  config flag (default `true`) globally enables/disables this. Setting it to
  `false` is useful while running large imports — you then `php artisan search:reindex`
  once afterwards.

Mappings are defined inside `Indexer::mappingFor(string $modelClass)`. The
common shape is a `keyword id`, two `date` timestamps, a `keyword _type`
(used by the global breakdown aggregation), plus model-specific text/keyword
fields with a `.keyword` subfield for sorting/aggregations.

### Adding a new searchable model

Suppose you add `Tag`:

1. Migration + Eloquent model with `protected $fillable`.
2. Have `Tag` implement `App\Search\Searchable`:
   ```php
   public function searchIndex(): string { return 'tags'; }
   public function toSearchArray(): array {
       return [
           'id'    => (string) $this->id,
           '_type' => 'tags',
           'name'  => $this->name,
           'slug'  => $this->slug,
           // ...
       ];
   }
   ```
3. Add a mapping branch in `Indexer::mappingFor()` for `Tag::class`.
4. Register the observer in `SearchServiceProvider::boot()`:
   ```php
   foreach ([Article::class, Author::class, Category::class, Comment::class, Tag::class] as $m) {
       $m::observe(SearchableObserver::class);
   }
   ```
5. Add `Tag::class` to `SearchService::TYPES`. The chip + breakdown + global
   search will pick it up automatically.
6. Add a `tags` branch to `SearchReindex::MAP` so the artisan command can
   bootstrap it.
7. Run `php artisan search:reindex --model=tags`.

### Reindexing

```bash
# Wipe + rebuild every index and reload all rows.
docker compose exec app php artisan search:reindex

# One model only.
docker compose exec app php artisan search:reindex --model=articles
```

The command drops the index (`indices().delete`), recreates it with the
explicit mapping, then chunks the Eloquent query (`->chunk(500, ...)`) into
`Indexer::bulkIndex()` and finally refreshes the index so docs are visible to
queries.

### Per-model search

`SearchService::searchModel($modelClass, $query, $size, $from)`:

- Builds a `multi_match` over per-model boosted fields. For articles:
  `title^4, excerpt^2, body, author_name^2, category_name^2, slug` with
  `fuzziness: AUTO`.
- Highlight is on, using `<mark>` tags, with `encoder: html` (ES escapes the
  source text — only the highlight tags remain as HTML).
- Returns hydrated Eloquent collections in ES relevance order, with `_score`
  and `_highlight` attributes attached to each model for the view layer.

### Global search and the chip-count problem

`SearchService::globalSearch($query, $size, $from, $only)` searches all four
indices. There are two non-obvious decisions baked in:

**(1) Type filtering uses `bool/filter`, not `post_filter`.**

`post_filter` runs *after* ranking and pagination — meaning if you ask "30
articles, filtered to articles", ES still ranks across all four indices first,
takes the top 30, then drops non-articles. For a query where comments outscore
articles, the resulting page would contain mostly comments, then drop them —
yielding only a handful of articles even though hundreds matched.

Solution: when `$only` is set, wrap the `multi_match` in `bool { must, filter
{ terms _type } }`. ES then ranks **only inside** the selected types, so the
top 30 are actually the deepest-ranked 30 of those types.

**(2) Per-type counts (the "chips") still need to reflect the full match set,
not the filtered set.**

If we naively count buckets of `_type` from the now-filtered query, the chip
for the *unselected* types would always say 0. That's useless — the user can't
see "Are there 200 comments matching that I'm currently hiding?".

Solution: a `global` aggregation that *escapes* the query context, then
re-applies just the `multi_match` (without the type filter) inside it:

```php
'aggs' => [
    'all_types' => [
        'global' => (object) [],
        'aggs' => [
            'matching' => [
                'filter' => $multiMatch,
                'aggs' => ['by_type' => ['terms' => ['field' => '_type']]],
            ],
        ],
    ],
]
```

Path to the buckets is then
`response.aggregations.all_types.matching.by_type.buckets`.

The returned API shape:

```json
{
  "query": "Provident",
  "total": 42,
  "took_ms": 338,
  "hits": [...],
  "breakdown": { "articles": 42, "authors": 8, "categories": 2, "comments": 44 }
}
```

`total` is the filtered count (matches the result list); `breakdown` is the
across-the-corpus count (drives the chips).

### Highlighting

There are **two** distinct highlight surfaces:

1. **In search results** — ES does the highlighting. `<mark>...</mark>` tags
   wrap each match, `encoder: html` escapes the rest. The frontend renders
   them via `x-html`. The layout has a CSS rule that styles `mark` (amber
   background + brown text + rounded pill).

2. **On the destination page after clicking a result** — the Blade view does
   the highlighting. When the user clicks a hit, the URL carries `?q=...`.
   Each page that renders user content runs it through
   `App\Support\Highlight::apply($text)`, which:
   - HTML-escapes the source text;
   - splits the query on whitespace, drops single-char terms;
   - case-insensitively wraps each match in `<mark>`;
   - returns safe HTML.

   The page also shows an "Highlighting matches for ..." banner with a
   "clear" link that strips `?q=` from the URL.

   For comment search hits, the URL adds `&comment={id}#comment-{id}`. The
   `ArticleController` reads `?comment={id}`, computes which paginated page
   contains that comment via a single `WHERE id > ?` count, and renders that
   page so the fragment anchor resolves correctly. A small inline script in
   `articles/show.blade.php` then `scrollIntoView({ behavior: 'smooth' })`s
   to the highlighted comment.

---

## Logging into ELK

Laravel logs go to Logstash via Monolog's `SocketHandler` over TCP. The
relevant pieces:

- `docker-compose.yml` passes `LOGSTASH_HOST=logstash`, `LOGSTASH_PORT=5000`
  (in-network port) and `LOG_STACK=single,logstash` into the app container.
- `docker/php/entrypoint.sh` writes those to `.env` on first boot.
- `config/logging.php` defines a `logstash` channel:
  ```php
  'logstash' => [
      'driver'   => 'monolog',
      'level'    => env('LOG_LEVEL', 'debug'),
      'handler'  => Monolog\Handler\SocketHandler::class,
      'handler_with' => [
          'connectionString' => 'tcp://'.env('LOGSTASH_HOST').':'.env('LOGSTASH_PORT'),
          'timeout' => 1.0, 'writingTimeout' => 1.0,
      ],
      'formatter'      => Monolog\Formatter\JsonFormatter::class,
      'formatter_with' => ['appendNewline' => true],
      'processors'     => [PsrLogMessageProcessor::class],
  ],
  ```
- `docker/logstash/pipeline/logstash.conf` has TCP/UDP inputs on 5000 with the
  `json_lines` / `json` codecs, tags every event with `laravel`, sets the
  Elasticsearch index to `laravel-logs-YYYY.MM.dd` (tags=`laravel`) or
  `logs-YYYY.MM.dd` (everything else, e.g. Beats input on 5044).

To watch logs flow end to end:

```bash
docker compose exec app php artisan tinker --execute='Log::info("hello", ["foo" => "bar"]);'
curl -s 'http://localhost:9200/_cat/indices/laravel-logs-*?v'
curl -s 'http://localhost:9200/laravel-logs-*/_search?size=5&pretty' \
     -H 'Content-Type: application/json' -d '{"sort":[{"@timestamp":"desc"}]}'
```

In Kibana, create a data view matching `laravel-logs-*` to browse them.

---

## Frontend

Server-rendered Blade with **Tailwind CDN** (`cdn.tailwindcss.com?plugins=typography`)
and **Alpine.js CDN** for interactivity. No Vite, no Node container.

Key surfaces:

- **Global header search** — every page has it; `x-data="globalSearch()"`
  with 300ms debounce calls `/api/search?q=...&size=8` and renders a dropdown.
  Pressing Enter or clicking "See all results" goes to `/search?q=...`.
- **Listing pages** — `/articles`, `/authors`, `/categories` use Laravel's
  built-in paginator. The article cards include `Highlight::apply()` for
  title/excerpt/author name, so navigating from one search-coloured page to
  another carries highlights along (the `?q` param is forwarded by the card
  links).
- **Detail pages** — `articles/show`, `authors/show`, `categories/show` all
  read `request('q')` and pass it through `Highlight::apply` for relevant
  fields. The article detail page paginates comments (20/page), accepts
  `?comment={id}` to jump to the page containing a specific comment, and
  scrolls to `#comment-{id}` after render.
- **Search page** — `/search` is Alpine-only. It receives `idleStats` from
  the controller (corpus counts per type) and renders 4 stat tiles. Each tile
  shows:
  - Idle (no query): big number = total in corpus, sub = "in corpus"
  - Active (query): big number = count on this page, sub = "X matching in corpus"
  - Click toggles a type filter.
  Tiles that have matches but none currently on the page get an amber border
  to invite the user to drill in. A summary line below the tiles shows
  `{total} results for "{q}" in {ms} ms`.

---

## HTTP endpoints

| Method | Path                          | Purpose                                                    |
|--------|-------------------------------|------------------------------------------------------------|
| GET    | `/`                           | Home with featured/latest articles + categories            |
| GET    | `/articles`                   | Paginated article grid                                     |
| GET    | `/articles/{slug}`            | Single article + paginated comments. Honors `?q=`, `?comment={id}`, `?page={n}` |
| GET    | `/authors`                    | Paginated authors                                          |
| GET    | `/authors/{id}`               | Author profile + their articles                            |
| GET    | `/categories`                 | Paginated categories                                       |
| GET    | `/categories/{slug}`          | Articles in a category                                     |
| GET    | `/search`                     | Search UI page (with idle corpus stats injected)           |
| GET    | `/api/search?q=...`           | Global search JSON. Accepts `size`, `from`, `types` (CSV)  |
| GET    | `/api/search/{type}?q=...`    | Per-model search JSON. `type` ∈ `articles\|authors\|categories\|comments` |
| GET    | `/up`                         | Laravel default healthcheck                                |

---

## Common workflows

```bash
# Bring everything up.
docker compose up -d --build

# Tail combined logs.
docker compose logs -f --tail=100

# Run an artisan command.
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed --class=DatabaseSeeder

# Open a tinker shell.
docker compose exec app php artisan tinker

# Install a Composer dep.
docker compose exec app composer require vendor/package

# Connect to Postgres.
docker compose exec postgres psql -U laravel -d laravel

# Inspect Elasticsearch indices.
curl 'http://localhost:9200/_cat/indices?v'
curl 'http://localhost:9200/app-articles/_search?pretty&size=1'

# Force a refresh after a bulk insert.
curl -X POST 'http://localhost:9200/app-*/_refresh'

# Rebuild all search indices from Postgres.
docker compose exec app php artisan search:reindex

# Wipe everything (containers + volumes — destroys data).
docker compose down -v
```

---

## Configuration

Most knobs live in two places:

**Compose-level** (`./.env` interpolated into `docker-compose.yml`):

| Var           | Default    | What it does                              |
|---------------|------------|--------------------------------------------|
| `DB_DATABASE` | `laravel`  | Postgres DB name (created on first boot)   |
| `DB_USERNAME` | `laravel`  | Postgres role                              |
| `DB_PASSWORD` | `secret`   | Postgres password                          |

**App-level** (`src/.env`, written by the entrypoint and editable after):

| Var                          | Default                  | What it does                                                  |
|------------------------------|--------------------------|----------------------------------------------------------------|
| `DB_CONNECTION`              | `pgsql`                  | Set by entrypoint.                                            |
| `DB_HOST`                    | `postgres`               | In-network hostname.                                          |
| `LOG_STACK`                  | `single,logstash`        | Stack channels to fan out to.                                 |
| `LOGSTASH_HOST`              | `logstash`               | In-network hostname.                                          |
| `LOGSTASH_PORT`              | `5000`                   | Container-side port (mapped to host 5001).                    |
| `ELASTICSEARCH_HOSTS`        | `http://elasticsearch:9200` | CSV of ES URLs.                                            |
| `ELASTICSEARCH_INDEX_PREFIX` | `app`                    | Prefix for `app-articles`, etc.                               |
| `ELASTICSEARCH_SYNC`         | `true`                   | Disable to silence the observer during big imports.           |

`config/elasticsearch.php` reads the latter three.

---

## Troubleshooting

**Bind error on host port 5000 when starting Logstash.**
macOS AirPlay Receiver uses 5000. The compose file maps Logstash's TCP/UDP
input to host **5001**. If your host has 5044, 9200, etc. taken by other
services, edit the `ports:` block in `docker-compose.yml`. The container-side
port stays 5000, so app-level config is unaffected.

**`Accept version must be either version 8 or 7, but found 9`** when reindexing.
Your `elasticsearch/elasticsearch` Composer dep resolved to v9.x but the
server is 8.13.4. Pin to v8:
```bash
docker compose exec app composer require 'elasticsearch/elasticsearch:^8.16' --update-with-all-dependencies
```

**`Container name "/elasticsearch" is already in use`.**
Older stacks left containers with the same `container_name`. Remove them:
```bash
docker rm elasticsearch kibana
docker compose up -d
```

**ES 400 / shard allocation issues right after start.**
Give ES ~30s to settle. The compose file has a healthcheck and gates
Logstash/Kibana behind it.

**No results in `laravel-logs-*` after writing logs.**
Either the Logstash channel isn't in `LOG_STACK`, or the connection failed
silently. Verify:
```bash
docker compose exec app php -r 'echo file_get_contents("php://temp"), gethostbyname("logstash"), "\n";'
docker compose logs logstash | tail -30
```

**Search results say "42 matches" in the chip but I only see 7 on the page.**
That's expected and the UI calls it out:
- The chip count is *matches in corpus*.
- The big number on top of the chip (when searching) is *count on this page*.
- The page is the top-30 by relevance across the selected types. To see all
  N of one type, click the tile to filter — ranking then happens inside that
  single type.

**Comment search hit linked to `/articles/7` and 404s.**
This was fixed by indexing `article_slug` on each comment. If you're seeing
it again on an old install, re-run `php artisan search:reindex --model=comments`.

**I changed `toSearchArray()` and the new fields aren't searchable.**
The observer indexes on every save, but mappings are set when the index is
created. If you added a new field (especially a typed one), you need to
recreate the index:
```bash
docker compose exec app php artisan search:reindex --model=articles
```

---

## Notable design decisions

- **No Laravel Scout.** Scout's ES drivers historically lag the latest Laravel
  major. Going direct against `elasticsearch/elasticsearch` v8 gives us full
  control over mappings, aggregations (`global` + `terms` + `top_hits`),
  highlighting, and `bool/filter` semantics that drive the chips correctly.
- **Filtering via `bool/filter`, not `post_filter`.** See the
  ["chip-count problem"](#global-search-and-the-chip-count-problem) section.
- **Indexing inside an observer, not via a queue.** For a single-node demo,
  synchronous indexing is fine. In production, move the `Indexer::index/delete`
  calls into a queued job so a slow ES doesn't block your save path. The
  `ELASTICSEARCH_SYNC=false` flag is the kill switch.
- **Tailwind via CDN.** Avoids needing Node/Vite in the container. Pay the
  one-time KB cost; the project stays fully PHP/Composer-only.
- **Highlights are dual-rendered.** ES does it for the search result list
  (highlight is a query-time concern that needs ES knowledge of analyzers),
  the server does it for content pages (so highlights persist after click-through).
- **All routes live in `routes/web.php`.** Laravel 11/13 ships without
  `routes/api.php` by default. Rather than `artisan install:api` (which adds
  Sanctum boilerplate we don't need), the `/api/search` endpoints are simply
  `web` routes under a `prefix('api')` group. Session middleware is harmless
  here.
