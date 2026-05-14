<?php

namespace App\Http\Controllers;

use App\Search\Registry;
use App\Search\SearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __construct(
        private readonly SearchService $search,
        private readonly Registry $registry,
    ) {}

    public function page(): View
    {
        $idleStats = collect($this->registry->types())
            ->mapWithKeys(fn ($t) => [$t => $this->registry->classFor($t)::count()])
            ->all();

        return view('search', ['idleStats' => $idleStats]);
    }

    public function global(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q'     => ['required', 'string', 'min:1', 'max:200'],
            'size'  => ['nullable', 'integer', 'min:1', 'max:100'],
            'from'  => ['nullable', 'integer', 'min:0', 'max:10000'],
            'types' => ['nullable', 'string'],
        ]);

        $only = isset($data['types'])
            ? array_values(array_filter(array_map('trim', explode(',', $data['types']))))
            : null;

        $size = (int) ($data['size'] ?? 20);
        $from = (int) ($data['from'] ?? 0);

        $result = $this->search->multiSearch(
            query: $data['q'],
            size:  $size,
            from:  $from,
            only:  $only,
        );

        return response()->json([
            'query'   => $data['q'],
            'took_ms' => $result['took_ms'],
            'results' => $this->formatResults($result['per_type'], $size, $from),
        ]);
    }

    public function model(Request $request, string $type): JsonResponse
    {
        if (! in_array($type, $this->registry->types(), true)) {
            abort(404, "Unknown search type '{$type}'");
        }

        $data = $request->validate([
            'q'    => ['required', 'string', 'min:1', 'max:200'],
            'size' => ['nullable', 'integer', 'min:1', 'max:100'],
            'from' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        $size = (int) ($data['size'] ?? 20);
        $from = (int) ($data['from'] ?? 0);

        $result = $this->search->searchByType(
            type:  $type,
            query: $data['q'],
            size:  $size,
            from:  $from,
        );

        return response()->json([
            'query'   => $data['q'],
            'took_ms' => $result['took_ms'],
            'results' => $this->formatResults([$type => $result], $size, $from),
        ]);
    }

    /**
     * Shape per-type results into the Meilisearch-style `results[]` payload:
     * one entry per indexUid, each with its own hits + pagination window.
     * `_formatted` is the source with highlighted fragments overlaid (mark
     * tags inline). `_rankingScore` is the raw ES _score.
     */
    private function formatResults(array $perType, int $size, int $from): array
    {
        $results = [];
        foreach ($perType as $type => $r) {
            $results[] = [
                'indexUid'           => $type,
                'hits'               => array_map(fn ($h) => [
                    '_formatted'    => $this->mergeFormatted($h['source'], $h['highlight']),
                    '_rankingScore' => $h['score'],
                ], $r['hits']),
                'limit'              => $size,
                'offset'             => $from,
                'estimatedTotalHits' => $r['total'],
            ];
        }
        return $results;
    }

    private function mergeFormatted(array $source, array $highlight): array
    {
        $formatted = $source;
        foreach ($highlight as $field => $fragments) {
            $formatted[$field] = is_array($fragments)
                ? implode(' … ', $fragments)
                : (string) $fragments;
        }
        return $formatted;
    }
}
