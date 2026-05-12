<?php

namespace App\Search;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Thin accessor over config/search.php — the single source of truth for
 * everything search-related (types, classes, mappings, eager-loads, alias
 * names, search field boosts, highlight options, sync flag).
 *
 * Every consumer (Indexer, SearchService, observer, reindex command, search
 * controllers) goes through this class instead of reading config directly,
 * so you only ever touch config/search.php to add or modify a searchable type.
 */
class Registry
{
    /** @var array<class-string, string> reverse map model class → type slug */
    private array $classToType;

    public function __construct(private readonly array $config)
    {
        $this->classToType = [];
        foreach ($this->config['models'] ?? [] as $type => $entry) {
            if (! empty($entry['class'])) {
                $this->classToType[$entry['class']] = $type;
            }
        }
    }

    // --------- Type list ---------

    /** @return array<int, string> */
    public function types(): array
    {
        return array_keys($this->config['models'] ?? []);
    }

    /** @return array<int, class-string> */
    public function classes(): array
    {
        return array_values($this->classToType ? array_flip($this->classToType) : []);
    }

    public function isSearchable(string|Model $modelOrClass): bool
    {
        $class = is_object($modelOrClass) ? $modelOrClass::class : $modelOrClass;
        return isset($this->classToType[$class]);
    }

    // --------- Type ↔ class ---------

    public function typeFor(string|Model $modelOrClass): string
    {
        $class = is_object($modelOrClass) ? $modelOrClass::class : $modelOrClass;
        if (! isset($this->classToType[$class])) {
            throw new InvalidArgumentException("Model {$class} is not registered as searchable in config/search.php");
        }
        return $this->classToType[$class];
    }

    /** @return class-string */
    public function classFor(string $type): string
    {
        $this->requireType($type);
        return $this->config['models'][$type]['class'];
    }

    // --------- Per-type config ---------

    /** @return array<int, string> */
    public function with(string $type): array
    {
        $this->requireType($type);
        return $this->config['models'][$type]['with'] ?? [];
    }

    /** @return array<int, string> */
    public function searchFields(string $type): array
    {
        $this->requireType($type);
        return $this->config['models'][$type]['search_fields'] ?? ['*'];
    }

    /** @return array<string, array<string, mixed>> */
    public function mapping(string $type): array
    {
        $this->requireType($type);
        return array_merge(
            $this->config['base_mapping'] ?? [],
            $this->config['models'][$type]['mapping'] ?? [],
        );
    }

    public function alias(string|Model $typeOrModel): string
    {
        $type = is_string($typeOrModel) && isset($this->config['models'][$typeOrModel])
            ? $typeOrModel
            : $this->typeFor($typeOrModel);

        return $this->config['prefix'].'-'.$type;
    }

    // --------- Global config ---------

    public function indexSettings(): array
    {
        return $this->config['index_settings'] ?? [];
    }

    public function highlight(): array
    {
        return $this->config['highlight'] ?? [];
    }

    /** @return array<int, string> */
    public function globalSearchFields(): array
    {
        return $this->config['global_search_fields'] ?? ['*'];
    }

    public function syncEnabled(): bool
    {
        return (bool) ($this->config['sync'] ?? true);
    }

    public function prefix(): string
    {
        return (string) ($this->config['prefix'] ?? 'app');
    }

    // --------- Helpers ---------

    private function requireType(string $type): void
    {
        if (! isset($this->config['models'][$type])) {
            throw new InvalidArgumentException(
                "Unknown search type '{$type}'. Known: ".implode(', ', $this->types())
            );
        }
    }
}
