<?php

namespace App\Providers;

use App\Observers\SearchableObserver;
use App\Search\Indexer;
use App\Search\Registry;
use Elastic\Elasticsearch\Client;
use Elastic\Elasticsearch\ClientBuilder;
use Illuminate\Support\ServiceProvider;

class SearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Registry::class, fn ($app) => new Registry($app['config']->get('search', [])));

        $this->app->singleton(Client::class, function ($app) {
            $cfg = $app['config']->get('search.connection', []);
            return ClientBuilder::create()
                ->setHosts((array) ($cfg['hosts'] ?? ['http://elasticsearch:9200']))
                ->setRetries((int) ($cfg['retries'] ?? 2))
                ->build();
        });

        $this->app->singleton(Indexer::class, fn ($app) => new Indexer(
            $app->make(Client::class),
            $app->make(Registry::class),
        ));
    }

    public function boot(): void
    {
        $registry = $this->app->make(Registry::class);

        foreach ($registry->classes() as $modelClass) {
            $modelClass::observe(SearchableObserver::class);
        }
    }
}
