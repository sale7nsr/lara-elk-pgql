<?php

namespace App\Observers;

use App\Jobs\SyncSearchIndex;
use App\Search\Registry;
use App\Search\Searchable;
use Illuminate\Database\Eloquent\Model;

class SearchableObserver
{
    public function __construct(private readonly Registry $registry) {}

    public function saved(Model $model): void
    {
        if ($this->shouldSkip($model)) {
            return;
        }
        SyncSearchIndex::dispatch('index', $model::class, $model->getKey());
    }

    public function deleted(Model $model): void
    {
        if ($this->shouldSkip($model)) {
            return;
        }
        SyncSearchIndex::dispatch('delete', $model::class, $model->getKey());
    }

    private function shouldSkip(Model $model): bool
    {
        return ! ($model instanceof Searchable)
            || ! $this->registry->syncEnabled()
            || ! $this->registry->isSearchable($model);
    }
}
