<?php

namespace App\Search;

/**
 * A model is "searchable" if it implements this interface and is listed under
 * config('search.models'). The type slug, mapping, eager-load relations and
 * search fields all live in config/search.php — the model only owns the
 * serialization step.
 */
interface Searchable
{
    /**
     * Return the array-shaped document to push to Elasticsearch. Must include
     * an `id` (string) and `_type` (the type slug) at minimum so the global
     * aggregation can bucket hits correctly.
     */
    public function toSearchArray(): array;
}
