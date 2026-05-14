<?php

namespace App\Search;

use Elastic\Elasticsearch\Client;

class SearchService
{
    public function __construct(
        private readonly Client $client,
        private readonly Registry $registry,
    ) {}

    /**
     * Per-type search. Returns raw ES hits (source + highlight + score) — the
     * controller flattens these into the Meilisearch-style `_formatted` shape.
     *
     * @return array{hits: array, total: int, took_ms: int}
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

        return $this->shapeIndexResult($type, $response);
    }

    /**
     * Fan out one query per type via _msearch so each index gets its own
     * pagination window (limit/offset) and its own highlight set — matching
     * the Meilisearch multi-search response shape.
     *
     * @return array{per_type: array<string, array{hits: array, total: int, took_ms: int}>, took_ms: int}
     */
    public function multiSearch(string $query, int $size = 20, int $from = 0, ?array $only = null): array
    {
        $types = $only
            ? array_values(array_intersect($this->registry->types(), $only))
            : $this->registry->types();

        if ($types === []) {
            return ['per_type' => [], 'took_ms' => 0];
        }

        $body = [];
        foreach ($types as $type) {
            $fields = $this->registry->searchFields($type);
            $body[] = ['index' => $this->registry->alias($type)];
            $body[] = [
                'from'      => $from,
                'size'      => $size,
                'query'     => $this->buildQuery($query, $fields),
                'highlight' => $this->highlightWithFields($fields),
            ];
        }

        $response = $this->client->msearch(['body' => $body])->asArray();
        $responses = $response['responses'] ?? [];

        $perType = [];
        foreach ($types as $i => $type) {
            $r = $responses[$i] ?? [];
            $perType[$type] = isset($r['error'])
                ? ['hits' => [], 'total' => 0, 'took_ms' => 0]
                : $this->shapeIndexResult($type, $r);
        }

        $tookMs = $response['took']
            ?? array_sum(array_map(fn ($r) => $r['took'] ?? 0, $responses));

        return ['per_type' => $perType, 'took_ms' => $tookMs];
    }

    // --------- helpers ---------

    private function shapeIndexResult(string $type, array $response): array
    {
        $hits = array_map(fn ($hit) => [
            'type'      => $type,
            'id'        => $hit['_id'],
            'score'     => $hit['_score'] ?? null,
            'index'     => $hit['_index'] ?? null,
            'source'    => $hit['_source'] ?? [],
            'highlight' => $hit['highlight'] ?? [],
        ], $response['hits']['hits'] ?? []);

        return [
            'hits'    => $hits,
            'total'   => $response['hits']['total']['value'] ?? 0,
            'took_ms' => $response['took'] ?? 0,
        ];
    }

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
        $bare = array_map(fn ($f) => explode('^', $f, 2)[0], $fields);

        return array_merge($this->registry->highlight(), [
            'fields' => array_fill_keys($bare, (object) []),
        ]);
    }
}
