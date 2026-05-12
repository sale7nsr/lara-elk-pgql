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

        $result = $this->search->globalSearch(
            query: $data['q'],
            size:  (int) ($data['size'] ?? 20),
            from:  (int) ($data['from'] ?? 0),
            only:  $only,
        );

        return response()->json([
            'query'     => $data['q'],
            'total'     => $result['total'],
            'took_ms'   => $result['took_ms'],
            'hits'      => $result['hits'],
            'breakdown' => $result['breakdown'],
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

        $result = $this->search->searchByType(
            type:  $type,
            query: $data['q'],
            size:  (int) ($data['size'] ?? 20),
            from:  (int) ($data['from'] ?? 0),
        );

        return response()->json([
            'type'    => $type,
            'query'   => $data['q'],
            'total'   => $result['total'],
            'took_ms' => $result['took_ms'],
            'hits'    => $result['hits']->map(function ($model) {
                $arr = $model->toArray();
                $arr['_score']     = $model->getAttribute('_score');
                $arr['_highlight'] = $model->getAttribute('_highlight');
                return $arr;
            }),
        ]);
    }
}
