<?php

namespace App\Console\Commands;

use App\Search\Indexer;
use App\Search\Registry;
use Illuminate\Console\Command;

class SearchReindex extends Command
{
    protected $signature = 'search:reindex
                            {--model= : Reindex a single model only (slug from config/search.php)}
                            {--chunk=1000 : DB chunk size for the bulk loader}';

    protected $description = 'Rebuild Elasticsearch indices with zero-downtime alias swap (config-driven)';

    public function handle(Indexer $indexer, Registry $registry): int
    {
        $only = $this->option('model');
        $types = $registry->types();

        if ($only !== null) {
            if (! in_array($only, $types, true)) {
                $this->error("Unknown model '{$only}'. Known: ".implode(', ', $types));
                return self::INVALID;
            }
            $types = [$only];
        }

        $chunk = max(50, (int) $this->option('chunk'));

        foreach ($types as $type) {
            $loaded = 0;
            $class  = $registry->classFor($type);
            $with   = $registry->with($type);

            $this->components->task("reindex {$type}", function () use ($indexer, $type, $class, $with, $chunk, &$loaded) {
                $result = $indexer->reindexWithSwap($type, function (string $newIndex) use ($class, $with, $chunk, $indexer, &$loaded) {
                    $class::query()->with($with)->chunkById($chunk, function ($models) use ($indexer, $newIndex, &$loaded) {
                        $loaded += $indexer->bulkIndex($models, $newIndex);
                    });
                });

                $this->getOutput()->newLine();
                $this->components->bulletList([
                    "alias:     {$result['alias']}",
                    "new index: {$result['new_index']}",
                    'replaced:  '.(empty($result['old_indices']) ? '(none — first build)' : implode(', ', $result['old_indices'])),
                ]);

                return true;
            });

            $this->components->info("indexed {$loaded} {$type}");
        }

        return self::SUCCESS;
    }
}
