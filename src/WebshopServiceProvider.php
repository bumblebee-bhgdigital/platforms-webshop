<?php

namespace Platform\Webshop;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Webshop – geschlossene Vorbestell-Shops mit Lieferzeiten.
 *
 * Steht für sich: keine Abhängigkeit zu PausePlus (reservation), in keine
 * Richtung. Wer einen Webshop hat, hat nicht unbedingt PausePlus – und umgekehrt.
 */
class WebshopServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/webshop.php', 'webshop');

        $this->app->bindIf(
            \Platform\Webshop\Contracts\PaymentGateway::class,
            \Platform\Webshop\Services\Payment\MollieGateway::class,
        );
    }

    public function boot(): void
    {
        $this->registerModule();

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'webshop');

        $this->publishes([
            __DIR__ . '/../config/webshop.php' => config_path('webshop.php'),
        ], 'webshop-config');

        $this->registerLivewireComponents();
        $this->registerTools();
    }

    /**
     * MCP-Werkzeuge bei der zentralen ToolRegistry anmelden.
     * Inert, wenn platform-core (Registry) nicht vorhanden ist.
     */
    protected function registerTools(): void
    {
        try {
            if (! class_exists(\Platform\Core\Tools\ToolRegistry::class)) {
                return;
            }

            $registry = resolve(\Platform\Core\Tools\ToolRegistry::class);

            foreach (self::tools() as $tool) {
                $registry->register($tool);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Webshop: Tools konnten nicht registriert werden: ' . $e->getMessage());
        }
    }

    /** @return list<\Platform\Webshop\Tools\WebshopTool> */
    public static function tools(): array
    {
        $t = 'Platform\\Webshop\\Tools\\';

        $tools = array_map(fn ($c) => new ($t . $c)(), [
            'ShopListTool', 'ShopCreateTool', 'ShopUpdateTool', 'ShopDeleteTool', 'ShopProductsUpdateTool',
            'SlotListTool', 'SlotBulkCreateTool', 'SlotUpdateTool', 'SlotDeleteTool',
            'CategoryListTool', 'CategoryBulkCreateTool', 'CategoryUpdateTool', 'CategoryDeleteTool',
            'ProductListTool', 'ProductCreateTool', 'ProductUpdateTool', 'ProductDeleteTool', 'ProductBulkCreateTool',
            'AccessCodeListTool', 'AccessCodeCreateTool', 'AccessCodeUpdateTool', 'AccessCodeDeleteTool',
            'StandListTool', 'StandBulkImportTool', 'StandDeleteTool',
            'OrderListTool', 'OrderGetTool', 'OrderCancelTool', 'OrderRefundTool', 'ProductionListTool', 'DeliveryListTool',
            'SettingsGetTool', 'SettingsUpdateTool',
        ]);

        foreach (['allergens', 'additives'] as $art) {
            foreach (['LabelListTool', 'LabelBulkUpsertTool', 'LabelDeleteTool'] as $c) {
                $tools[] = new ($t . $c)($art);
            }
        }

        return $tools;
    }

    protected function registerModule(): void
    {
        try {
            if (
                class_exists(\Platform\Core\PlatformCore::class) &&
                \Platform\Core\PlatformCore::modulesTableExists()
            ) {
                \Platform\Core\PlatformCore::registerModule([
                    'key'        => 'webshop',
                    'title'      => 'Webshop',
                    'group'      => 'operations',
                    'routing'    => config('webshop.routing'),
                    'guard'      => config('webshop.guard'),
                    'navigation' => config('webshop.navigation'),
                ]);

                if (\Platform\Core\PlatformCore::getModule('webshop')) {
                    \Platform\Core\Routing\ModuleRouter::group('webshop', function () {
                        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
                    });

                    // Kaufbeleg über signierten Link – ohne Login.
                    \Platform\Core\Routing\ModuleRouter::group('webshop', function () {
                        $this->loadRoutesFrom(__DIR__ . '/../routes/public.php');
                    }, requireAuth: false);

                    // Mollie-Webhook – /api/webshop, ohne Auth.
                    \Platform\Core\Routing\ModuleRouter::apiGroup('webshop', function () {
                        $this->loadRoutesFrom(__DIR__ . '/../routes/api.php');
                    }, requireAuth: false);

                    // Gast-API fürs Shop-Frontend – /api/webshop/guest, Token (api.auth).
                    \Platform\Core\Routing\ModuleRouter::apiGroup('webshop', function () {
                        $this->loadRoutesFrom(__DIR__ . '/../routes/guest-api.php');
                    }, requireAuth: true);
                }
            }
        } catch (\Throwable $e) {
            // Silent fail – platform-core nicht installiert
        }
    }

    protected function registerLivewireComponents(): void
    {
        $basePath = __DIR__ . '/Livewire';

        if (! is_dir($basePath) || ! class_exists(Livewire::class)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basePath));

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relativePath = str_replace($basePath . DIRECTORY_SEPARATOR, '', $file->getPathname());
            $class        = 'Platform\\Webshop\\Livewire\\' . str_replace(['/', '.php'], ['\\', ''], $relativePath);

            if (! class_exists($class)) {
                continue;
            }

            $alias = 'webshop.' . str_replace(['\\', '/'], '.', Str::kebab(str_replace('.php', '', $relativePath)));

            Livewire::component($alias, $class);
        }
    }
}
