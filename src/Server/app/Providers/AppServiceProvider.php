<?php

namespace App\Providers;

use App\Auth\JwtTokens;
use App\Ledger\Ledger;
use App\Ledger\LedgerKindDefinition;
use App\Ledger\LedgerKindRegistry;
use App\Models\User;
use App\Search\ItemSearchMapper;
use App\Search\ItemSearchSync;
use App\Search\MySqlSearchIndex;
use App\Search\SearchIndex;
use App\Search\SearchSchemaRegistry;
use App\Services\ItemService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Ledger: the kinds this site accepts come from config/ledger.php.
        $this->app->singleton(LedgerKindRegistry::class, function () {
            $registry = new LedgerKindRegistry;
            foreach (config('ledger.kinds', []) as $kind => $options) {
                $registry->register(LedgerKindDefinition::fromConfig($kind, $options));
            }

            return $registry;
        });
        $this->app->singleton(Ledger::class);

        // Search: one index for every content type; schemas come from config/search.php.
        $this->app->singleton(SearchSchemaRegistry::class, fn () => SearchSchemaRegistry::fromConfig(config('search.schemas', [])));
        $this->app->singleton(SearchIndex::class, fn ($app) => new MySqlSearchIndex(
            $app->make(SearchSchemaRegistry::class),
            (int) config('search.max_take', 100),
        ));
        $this->app->singleton(ItemSearchMapper::class, fn () => new ItemSearchMapper(config('search.site_key')));
        $this->app->singleton(ItemSearchSync::class, fn ($app) => new ItemSearchSync(
            $app->make(SearchIndex::class),
            $app->make(ItemSearchMapper::class),
            $app->make(SearchSchemaRegistry::class),
            config('search.site_key'),
        ));
        $this->app->singleton(ItemService::class, fn ($app) => new ItemService($app->make(ItemSearchSync::class)));
        $this->app->singleton(JwtTokens::class);
    }

    public function boot(): void
    {
        Auth::viaRequest('jwt', function (Request $request) {
            $token = $request->bearerToken();
            if ($token === null) {
                return null;
            }
            $id = app(JwtTokens::class)->userId($token);

            return $id === null ? null : User::query()->find($id);
        });
    }
}
