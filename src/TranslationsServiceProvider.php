<?php

namespace LaveroAdmin\Admin\Translations;

use Illuminate\Support\ServiceProvider;
use LaveroAdmin\Admin\Translations\Commands\MakeMigrationCommand;
use LaveroAdmin\Admin\Translations\Commands\MakeMigrationsCommand;
use LaveroAdmin\Admin\Translations\Contracts\LocaleManagerContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslatableContract;
use LaveroAdmin\Admin\Translations\Contracts\TranslationStoreContract;
use LaveroAdmin\Admin\Translations\Form\FieldAdapterRegistry;
use LaveroAdmin\Admin\Translations\Form\FormTranslatableManager;
use LaveroAdmin\Admin\Translations\Form\TranslatableGroupField;
use LaveroAdmin\Admin\Translations\Grid\GridLocaleSwitcher;
use LaveroAdmin\Admin\Translations\Grid\TranslatableDisplayer;
use LaveroAdmin\Admin\Translations\Grid\TranslatableEqualFilter;
use LaveroAdmin\Admin\Translations\Grid\TranslatableLikeFilter;
use LaveroAdmin\Admin\Translations\Grid\TranslationStatusDisplayer;
use LaveroAdmin\Admin\Translations\Migrations\MigrationGenerator;
use LaveroAdmin\Admin\Translations\Migrations\ModelDiscovery;
use LaveroAdmin\Admin\Translations\Storage\DatabaseTranslationStore;
use LaveroAdmin\Admin\Translations\Support\LocaleManager;
use LaveroAdmin\Admin\Translations\Support\TranslationRepository;
use LaveroAdmin\Admin\Translations\Support\TranslationResolver;

class TranslationsServiceProvider extends ServiceProvider
{
    protected static bool $gridInitRegistered = false;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/translatable.php', 'translatable');

        $this->app->singleton(LocaleManagerContract::class, static function (): LocaleManagerContract {
            return new LocaleManager();
        });
        $this->app->alias(LocaleManagerContract::class, LocaleManager::class);
        $this->app->alias(LocaleManagerContract::class, 'lavero.translatable.locales');

        $this->app->singleton(TranslationStoreContract::class, static function (): TranslationStoreContract {
            return new DatabaseTranslationStore();
        });

        $this->app->singleton(TranslationResolver::class, static function ($app): TranslationResolver {
            return new TranslationResolver(
                $app->make(LocaleManagerContract::class),
                $app->make(TranslationStoreContract::class)
            );
        });

        $this->app->singleton(TranslationRepository::class, static function ($app): TranslationRepository {
            return new TranslationRepository(
                $app->make(LocaleManagerContract::class),
                $app->make(TranslationStoreContract::class),
                $app->make(TranslationResolver::class)
            );
        });

        $this->app->singleton(FieldAdapterRegistry::class, static function (): FieldAdapterRegistry {
            return new FieldAdapterRegistry();
        });

        $this->app->singleton(ModelDiscovery::class, static function (): ModelDiscovery {
            return new ModelDiscovery();
        });

        $this->app->singleton(MigrationGenerator::class, static function (): MigrationGenerator {
            return new MigrationGenerator();
        });
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'lavero-admin-translations');
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'lavero-admin-translations');
        $this->loadUnpublishedMigrations(__DIR__ . '/../database/migrations');

        $this->registerPublishing();
        $this->registerCommands();
        $this->registerLaveroAdminIntegration();
    }

    /**
     * Register publishable resources for safe customization.
     *
     * @return void
     */
    protected function registerPublishing(): void
    {
        $langPath = function_exists('lang_path')
            ? lang_path('vendor/lavero-admin-translations')
            : resource_path('lang/vendor/lavero-admin-translations');

        $this->publishes([
            __DIR__ . '/../config/translatable.php' => config_path('translatable.php'),
        ], 'lavero-admin-translations-config');

        $this->publishes([
            __DIR__ . '/../resources/views' => resource_path('views/vendor/lavero-admin-translations'),
        ], 'lavero-admin-translations-views');

        $this->publishes([
            __DIR__ . '/../resources/lang' => $langPath,
        ], 'lavero-admin-translations-lang');

        $this->publishes([
            __DIR__ . '/../resources/assets' => public_path('vendor/lavero-admin-translations'),
        ], 'lavero-admin-translations-assets');

        $this->publishes([
            __DIR__ . '/../database/migrations' => database_path('migrations'),
        ], 'lavero-admin-translations-migrations');
    }

    /**
     * Register package migrations that have not been published to the application.
     *
     * @param string $directory Absolute path to the package migrations directory.
     *
     * @return void
     */
    protected function loadUnpublishedMigrations(string $directory): void
    {
        $this->callAfterResolving('migrator', static function ($migrator) use ($directory): void {
            foreach (glob($directory . '/*.php') ?: [] as $file) {
                if (!file_exists(database_path('migrations/' . basename($file)))) {
                    $migrator->path($file);
                }
            }
        });
    }

    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                MakeMigrationsCommand::class,
                MakeMigrationCommand::class,
            ]);
        }
    }

    protected function registerLaveroAdminIntegration(): void
    {
        if (!class_exists('LaveroAdmin\\Admin\\Admin')) {
            return;
        }

        if (!Translations::boot()) {
            return;
        }

        $this->registerAdminMacrosAndHooks();

        \LaveroAdmin\Admin\Admin::booting(function (): void {
            $this->registerAdminMacrosAndHooks();
        });
    }

    public function registerAdminMacrosAndHooks(): void
    {
        // Form Field API: $form->text('title')->translatable($options = [])
        if (class_exists('LaveroAdmin\\Admin\\Form\\Field') && !\LaveroAdmin\Admin\Form\Field::hasMacro('translatable')) {
            \LaveroAdmin\Admin\Form\Field::macro('translatable', function ($options = []) {
                /** @var \LaveroAdmin\Admin\Form\Field $this */
                $opts = is_array($options) ? $options : (bool) $options;
                if ($opts === false) {
                    return $this;
                }

                if ($this->form instanceof \LaveroAdmin\Admin\Form) {
                    FormTranslatableManager::forForm($this->form)->registerField(
                        $this,
                        is_array($opts) ? $opts : []
                    );
                }

                return $this;
            });
        }

        // Form Group API: $form->translatable(function ($form) { ... })
        if (class_exists('LaveroAdmin\\Admin\\Form')) {
            \LaveroAdmin\Admin\Form::extend('translatable', TranslatableGroupField::class);
        }

        // Grid Column Displayers: ->translatable() and ->translationStatus()
        if (class_exists('LaveroAdmin\\Admin\\Grid\\Column')) {
            \LaveroAdmin\Admin\Grid\Column::extend('translatable', TranslatableDisplayer::class);
            \LaveroAdmin\Admin\Grid\Column::extend('translationStatus', TranslationStatusDisplayer::class);
        }

        // Grid Filters: $filter->translatableLike(...) / $filter->translatableEqual(...)
        if (class_exists('LaveroAdmin\\Admin\\Grid\\Filter')) {
            \LaveroAdmin\Admin\Grid\Filter::extend('translatableLike', TranslatableLikeFilter::class);
            \LaveroAdmin\Admin\Grid\Filter::extend('translatableEqual', TranslatableEqualFilter::class);
        }

        // Grid Macros: $grid->localeSwitcher() and $grid->translationStatus()
        if (class_exists('LaveroAdmin\\Admin\\Grid')) {
            if (!\LaveroAdmin\Admin\Grid::hasMacro('localeSwitcher')) {
                \LaveroAdmin\Admin\Grid::macro('localeSwitcher', function (?string $queryKey = null) {
                    /** @var \LaveroAdmin\Admin\Grid $this */
                    $this->tools(static function (\LaveroAdmin\Admin\Grid\Tools $tools) use ($queryKey): void {
                        $tools->append(new GridLocaleSwitcher($queryKey));
                    });

                    return $this;
                });
            }

            if (!\LaveroAdmin\Admin\Grid::hasMacro('translationStatus')) {
                \LaveroAdmin\Admin\Grid::macro('translationStatus', function (?string $label = null, ?array $requiredAttributes = null) {
                    /** @var \LaveroAdmin\Admin\Grid $this */
                    $colLabel = $label ?: trans('lavero-admin-translations::translatable.content_language');

                    return $this->column('__translation_status', $colLabel)
                        ->displayUsing(TranslationStatusDisplayer::class, [$requiredAttributes]);
                });
            }

            if (!static::$gridInitRegistered) {
                static::$gridInitRegistered = true;

                \LaveroAdmin\Admin\Grid::init(static function (\LaveroAdmin\Admin\Grid $grid): void {
                    $eloquent = $grid->model()->eloquent();
                    if (!$eloquent instanceof TranslatableContract) {
                        return;
                    }

                    // Always eager-load translations to prevent N+1 queries.
                    $grid->model()->with('translations');

                    // Apply requested content locale without touching app.locale.
                    $queryKey = (string) config('translatable.grid.locale_query_key', '_locale');
                    if (function_exists('request') && request()->has($queryKey)) {
                        $requested = (string) request()->query($queryKey);
                        $manager = app(LocaleManagerContract::class);
                        if ($manager->has($requested)) {
                            $manager->setCurrent($requested);
                        }
                    }
                });
            }
        }
    }
}
