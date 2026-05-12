<?php

use App\Models\Article;
use App\Models\Author;
use App\Models\Category;
use App\Models\Comment;

return [

    /*
    |--------------------------------------------------------------------------
    | Elasticsearch connection
    |--------------------------------------------------------------------------
    | Hosts that the elasticsearch/elasticsearch v8 client connects to. The
    | comma-separated env var stays string-friendly for compose/.env.
    */
    'connection' => [
        'hosts'   => array_map('trim', explode(',', (string) env('ELASTICSEARCH_HOSTS', 'http://elasticsearch:9200'))),
        'retries' => (int) env('ELASTICSEARCH_RETRIES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Index naming + observer sync toggle
    |--------------------------------------------------------------------------
    | Each model's alias becomes `{prefix}-{type}`, e.g. "app-articles". The
    | physical index behind the alias is "{alias}-v{timestamp}-{rand}". Set
    | sync=false to disable the live observer (useful during a bulk import,
    | follow it with `php artisan search:reindex`).
    */
    'prefix' => env('ELASTICSEARCH_INDEX_PREFIX', 'app'),
    'sync'   => filter_var(env('ELASTICSEARCH_SYNC', true), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Default ES index settings
    |--------------------------------------------------------------------------
    | Used at create-time for every versioned physical index.
    */
    'index_settings' => [
        'number_of_shards'   => (int) env('ELASTICSEARCH_SHARDS', 1),
        'number_of_replicas' => (int) env('ELASTICSEARCH_REPLICAS', 0),
        'analysis' => [
            'analyzer' => [
                'default' => [
                    'type'      => 'standard',
                    'stopwords' => '_english_',
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Mapping fields applied to every searchable doc
    |--------------------------------------------------------------------------
    | Each per-model mapping below is merged on top of this base.
    */
    'base_mapping' => [
        'id'         => ['type' => 'keyword'],
        '_type'      => ['type' => 'keyword'],
        'created_at' => ['type' => 'date'],
        'updated_at' => ['type' => 'date'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Searchable models — the single source of truth for everything per-type
    |--------------------------------------------------------------------------
    |
    | Keyed by the type slug used in URLs (`/api/search/{type}`) and in the
    | `_type` field of every ES doc. Per-type config:
    |
    |   - class:          Eloquent model class
    |   - with:           relations eager-loaded for both observer and reindex,
    |                     so toSearchArray() never N+1's
    |   - search_fields:  multi_match field list for per-type search (`^N` boost)
    |   - mapping:        ES mapping fields specific to this type. Merged on
    |                     top of `base_mapping`.
    |
    | To add a new searchable model: add one entry here and (a) implement
    | App\Search\Searchable::toSearchArray() on the model, (b) add a SearchReindex
    | branch is no longer needed — the command walks this list. That's it.
    */
    'models' => [

        'articles' => [
            'class'         => Article::class,
            'with'          => ['author', 'category'],
            'search_fields' => ['title^4', 'excerpt^2', 'body', 'author_name^2', 'category_name^2', 'slug'],
            'mapping'       => [
                'title'         => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
                'slug'          => ['type' => 'keyword'],
                'excerpt'       => ['type' => 'text'],
                'body'          => ['type' => 'text'],
                'author_id'     => ['type' => 'long'],
                'author_name'   => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
                'category_id'   => ['type' => 'long'],
                'category_name' => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
                'published_at'  => ['type' => 'date'],
            ],
        ],

        'authors' => [
            'class'         => Author::class,
            'with'          => [],
            'search_fields' => ['name^4', 'email^2', 'bio'],
            'mapping'       => [
                'name'  => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
                'email' => ['type' => 'keyword'],
                'bio'   => ['type' => 'text'],
            ],
        ],

        'categories' => [
            'class'         => Category::class,
            'with'          => [],
            'search_fields' => ['name^4', 'slug^2', 'description'],
            'mapping'       => [
                'name'        => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
                'slug'        => ['type' => 'keyword'],
                'description' => ['type' => 'text'],
            ],
        ],

        'comments' => [
            'class'         => Comment::class,
            'with'          => ['article'],
            'search_fields' => ['body^2', 'author_name^2', 'article_title'],
            'mapping'       => [
                'body'          => ['type' => 'text'],
                'author_name'   => ['type' => 'text', 'fields' => ['keyword' => ['type' => 'keyword']]],
                'article_id'    => ['type' => 'long'],
                'article_slug'  => ['type' => 'keyword'],
                'article_title' => ['type' => 'text'],
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global (multi-index) search query fields
    |--------------------------------------------------------------------------
    | Used by /api/search to score across all four indices at once.
    */
    'global_search_fields' => [
        '*^1', 'title^4', 'name^4', 'body^2', 'excerpt^2', 'bio', 'description',
    ],

    /*
    |--------------------------------------------------------------------------
    | Highlight config
    |--------------------------------------------------------------------------
    | Applied to every per-type and global search request. encoder=html keeps
    | source text escape-safe so x-html in the frontend doesn't ship XSS.
    */
    'highlight' => [
        'pre_tags'            => ['<mark>'],
        'post_tags'           => ['</mark>'],
        'encoder'             => 'html',
        'fragment_size'       => 160,
        'number_of_fragments' => 2,
    ],

];
