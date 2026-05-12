<?php

namespace App\Jobs;

use App\Search\Indexer;
use App\Search\Searchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SyncSearchIndex implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 5;
    public int $backoff = 5;

    public function __construct(
        public string $action,
        public string $modelClass,
        public int|string $modelId,
    ) {
        $this->onQueue('search');
    }

    /**
     * Re-fetch the model on handle so we always send the freshest state to ES
     * — even if multiple jobs queued up for the same id, we converge on the
     * current DB state. The Indexer reads $model->updated_at to set
     * version_type=external, which lets ES reject any out-of-order writes
     * with a 409 (handled as a soft-fail).
     */
    public function handle(Indexer $indexer): void
    {
        if ($this->action === 'delete') {
            $indexer->deleteById($this->modelClass, $this->modelId);
            return;
        }

        if ($this->action !== 'index') {
            return;
        }

        $model = $this->modelClass::query()->find($this->modelId);

        if (! $model) {
            // The model was deleted between dispatch and handle. Make sure
            // the doc is gone from ES as well.
            $indexer->deleteById($this->modelClass, $this->modelId);
            return;
        }

        if (! ($model instanceof Searchable)) {
            return;
        }

        $indexer->index($model);
    }
}
