<?php

namespace App\Search;

use Elastic\Elasticsearch\Client;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;

class SearchService
{
    public function __construct(
        private readonly Client $client,
        private readonly Registry $registry,
    ) {}

    /**
     * Per-type search. Returns hydrated Eloquent models in relevance order
     * with _score + _highlight attributes attached.
     *
     * @return array{hits: Collection, total: int, took_ms: int}
     */
    public function searchByType(string $type, string $query, int $size = 20, int $from = 0): array
    {
        $alias  = $this->registry->alias($type);
        $fields = $this->registry->searchFields($type);

        $response = $this->client->search([
            'index' => $alias,
            'body'  => [
                'from'      => $from,
                'size'      => $size,
                'query'     => $this->buildQuery($query, $fields),
                'highlight' => $this->highlightWithFields($fields),
            ],
        ])->asArray();

        $hits = $response['hits']['hits'] ?? [];
        $ids  = array_map(fn ($h) => $h['_id'], $hits);

        if ($ids === []) {
            return ['hits' => new Collection, 'total' => 0, 'took_ms' => $response['took'] ?? 0];
        }

        $modelClass = $this->registry->classFor($type);
        $models     = $modelClass::query()->whereIn('id', $ids)->get()->keyBy('id');

        $ordered = collect($hits)
            ->map(function ($hit) use ($models) {
                $model = $models->get($hit['_id']);
                if ($model) {
                    $model->setAttribute('_score', $hit['_score'] ?? null);
                    $model->setAttribute('_highlight', $hit['highlight'] ?? []);
                }
                return $model;
            })
            ->filter()
            ->values();

        return [
            'hits'    => $ordered,
            'total'   => $response['hits']['total']['value'] ?? 0,
            'took_ms' => $response['took'] ?? 0,
        ];
    }

    /**
     * Cross-index search. Type filter (when set) is applied inside the main
     * query via bool/filter so the top-N hits are ranked WITHIN selected
     * types. The per-type breakdown for the chips is computed in a `global`
     * aggregation that escapes the query context so chip counts always reflect
     * the full match set regardless of which filters are toggled.
     *
     * @return array{hits: array, total: int, took_ms: int, breakdown: array<string, int>}
     */
    public function globalSearch(string $query, int $size = 20, int $from = 0, ?array $only = null): array
    {
        $allIndices = array_map(fn ($t) => $this->registry->alias($t), $this->registry->types());

        $multiMatch = [
            'multi_match' => [
                'query'     => $query,
                'type'      => 'best_fields',
                'fields'    => $this->registry->globalSearchFields(),
                'fuzziness' => 'AUTO',
            ],
        ];

        $allowedTypes = $only
            ? array_values(array_intersect($this->registry->types(), $only))
            : null;

        $mainQuery = $allowedTypes
            ? ['bool' => [
                'must'   => [$multiMatch],
                'filter' => [['terms' => ['_type' => $allowedTypes]]],
            ]]
            : $multiMatch;

        $body = [
            'from'      => $from,
            'size'      => $size,
            'query'     => $mainQuery,
            'aggs'      => [
                'all_types' => [
                    'global' => (object) [],
                    'aggs'   => [
                        'matching' => [
                            'filter' => $multiMatch,
                            'aggs'   => [
                                'by_type' => ['terms' => ['field' => '_type', 'size' => 20]],
                            ],
                        ],
                    ],
                ],
            ],
            'highlight' => $this->highlightWithFields(['*']),
        ];

        $response = $this->client->search([
            'index' => implode(',', $allIndices),
            'body'  => $body,
            'ignore_unavailable' => true,
        ])->asArray();

        $hits = collect($response['hits']['hits'] ?? [])->map(fn ($hit) => [
            'type'      => Arr::get($hit, '_source._type', 'unknown'),
            'id'        => $hit['_id'],
            'score'     => $hit['_score'] ?? null,
            'index'     => $hit['_index'] ?? null,
            'source'    => $hit['_source'] ?? [],
            'highlight' => $hit['highlight'] ?? [],
        ])->all();

        $breakdown = array_fill_keys($this->registry->types(), 0);
        foreach ($response['aggregations']['all_types']['matching']['by_type']['buckets'] ?? [] as $bucket) {
            if (isset($breakdown[$bucket['key']])) {
                $breakdown[$bucket['key']] = $bucket['doc_count'];
            }
        }

        return [
            'hits'      => $hits,
            'total'     => $response['hits']['total']['value'] ?? 0,
            'took_ms'   => $response['took'] ?? 0,
            'breakdown' => $breakdown,
        ];
    }

    // --------- helpers ---------

    private function buildQuery(string $query, array $fields): array
    {
        if (trim($query) === '') {
            return ['match_all' => (object) []];
        }
        return [
            'multi_match' => [
                'query'     => $query,
                'type'      => 'best_fields',
                'fields'    => $fields,
                'fuzziness' => 'AUTO',
            ],
        ];
    }

    private function highlightWithFields(array $fields): array
    {
        // Strip ^N boosts and use the bare field names for highlighting.
        $bare = array_map(fn ($f) => explode('^', $f, 2)[0], $fields);

        return array_merge($this->registry->highlight(), [
            'fields' => array_fill_keys($bare, (object) []),
        ]);
    }
}
