<?php

namespace App\Search;

use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\Exception\ClientResponseException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

class Indexer
{
    public function __construct(
        private readonly Client $client,
        private readonly Registry $registry,
    ) {}

    /**
     * Index a single model. Writes target the alias, so live writes always
     * hit whichever physical index the alias currently points at — including
     * mid-reindex when two versions co-exist briefly. version_type=external
     * ensures out-of-order/retried jobs can't clobber newer state with older
     * data: ES rejects (409) any write whose version isn't strictly greater
     * than the stored version.
     */
    public function index(Model&Searchable $model, ?int $version = null): void
    {
        $params = [
            'index' => $this->registry->alias($model),
            'id'    => (string) $model->getKey(),
            'body'  => $model->toSearchArray(),
        ];

        $v = $version ?? $this->versionFor($model);
        if ($v !== null) {
            $params['version']      = $v;
            $params['version_type'] = 'external';
        }

        try {
            $this->client->index($params);
        } catch (ClientResponseException $e) {
            if ($e->getCode() !== 409) {
                Log::warning('elasticsearch index failed', [
                    'model' => $model::class,
                    'id'    => $model->getKey(),
                    'error' => $e->getMessage(),
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('elasticsearch index failed', [
                'model' => $model::class,
                'id'    => $model->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function delete(Model&Searchable $model): void
    {
        $this->deleteById($model::class, $model->getKey());
    }

    public function deleteById(string $modelClass, string|int $id): void
    {
        try {
            $this->client->delete([
                'index' => $this->registry->alias($modelClass),
                'id'    => (string) $id,
            ]);
        } catch (ClientResponseException $e) {
            if (! in_array($e->getCode(), [404, 409], true)) {
                Log::warning('elasticsearch delete failed', [
                    'model' => $modelClass, 'id' => $id, 'error' => $e->getMessage(),
                ]);
            }
        } catch (Throwable $e) {
            Log::warning('elasticsearch delete failed', [
                'model' => $modelClass, 'id' => $id, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Bulk index. When $forceIndex is set (reindex command), every doc lands
     * in that explicit physical index so we can fill v2 before swapping.
     */
    public function bulkIndex(iterable $models, ?string $forceIndex = null): int
    {
        $body  = [];
        $count = 0;

        foreach ($models as $model) {
            $action = [
                '_index' => $forceIndex ?? $this->registry->alias($model),
                '_id'    => (string) $model->getKey(),
            ];
            if ($v = $this->versionFor($model)) {
                $action['version']      = $v;
                $action['version_type'] = 'external';
            }
            $body[] = ['index' => $action];
            $body[] = $model->toSearchArray();
            $count++;
        }

        if ($body === []) {
            return 0;
        }

        $response = $this->client->bulk(['refresh' => false, 'body' => $body])->asArray();

        if (! empty($response['errors'])) {
            $serious = collect($response['items'] ?? [])
                ->pluck('index.error')
                ->filter(fn ($e) => $e && ($e['type'] ?? '') !== 'version_conflict_engine_exception');

            if ($serious->isNotEmpty()) {
                Log::warning('elasticsearch bulk had non-version-conflict errors', [
                    'count'  => $serious->count(),
                    'sample' => $serious->take(3)->all(),
                ]);
            }
        }

        return $count;
    }

    /**
     * Zero-downtime reindex via alias swap.
     *
     *  1. Compute a fresh physical index name `{alias}-v{timestamp}`.
     *  2. Create it with the type's mapping (config-driven).
     *  3. Hand it to $loader($newIndex) which bulk-loads everything.
     *  4. Refresh, then atomically swap the alias to point at the new index.
     *  5. Delete leftover physical indices that matched the alias pattern.
     */
    public function reindexWithSwap(string $type, callable $loader): array
    {
        $alias    = $this->registry->prefix().'-'.$type;
        $newIndex = $alias.'-v'.now()->format('YmdHis').'-'.substr(bin2hex(random_bytes(2)), 0, 4);

        $this->createIndex($newIndex, $this->registry->mapping($type));

        $loader($newIndex);

        $this->client->indices()->refresh(['index' => $newIndex]);

        $oldPhysical = $this->swapAlias($alias, $newIndex);

        foreach ($this->discoverVersionedIndices($alias) as $idx) {
            if ($idx === $newIndex) continue;
            try { $this->client->indices()->delete(['index' => $idx]); }
            catch (Throwable) { /* best effort */ }
        }

        return ['alias' => $alias, 'new_index' => $newIndex, 'old_indices' => $oldPhysical];
    }

    /** Refresh the alias (so writes become searchable). */
    public function refresh(string $type): void
    {
        $this->client->indices()->refresh(['index' => $this->registry->prefix().'-'.$type]);
    }

    // --------- internals ---------

    private function versionFor(Model $model): ?int
    {
        $ts = $model->updated_at ?? $model->created_at ?? null;
        return $ts ? (int) $ts->getPreciseTimestamp(6) : null;
    }

    private function createIndex(string $name, array $mapping): void
    {
        $this->client->indices()->create([
            'index' => $name,
            'body'  => [
                'settings' => $this->registry->indexSettings(),
                'mappings' => ['properties' => $mapping],
            ],
        ]);
    }

    private function swapAlias(string $alias, string $newIndex): array
    {
        $actions    = [];
        $oldTargets = $this->aliasTargets($alias);

        if ($oldTargets !== []) {
            foreach ($oldTargets as $old) {
                $actions[] = ['remove' => ['index' => $old, 'alias' => $alias]];
            }
        } elseif ($this->indexExists($alias)) {
            // Migration from pre-alias state: drop the concrete index in the
            // same atomic call that creates the alias.
            $actions[] = ['remove_index' => ['index' => $alias]];
            $oldTargets = [$alias];
        }

        $actions[] = ['add' => ['index' => $newIndex, 'alias' => $alias]];
        $this->client->indices()->updateAliases(['body' => ['actions' => $actions]]);

        return $oldTargets;
    }

    private function aliasTargets(string $alias): array
    {
        try {
            return array_keys($this->client->indices()->getAlias(['name' => $alias])->asArray());
        } catch (ClientResponseException $e) {
            if ($e->getCode() === 404) return [];
            throw $e;
        }
    }

    private function indexExists(string $name): bool
    {
        try {
            return $this->client->indices()->exists(['index' => $name])->getStatusCode() === 200;
        } catch (Throwable) {
            return false;
        }
    }

    private function discoverVersionedIndices(string $alias): array
    {
        try {
            return array_keys($this->client->indices()->get([
                'index'              => $alias.'-v*',
                'ignore_unavailable' => true,
            ])->asArray());
        } catch (Throwable) {
            return [];
        }
    }
}
