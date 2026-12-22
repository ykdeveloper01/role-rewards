<?php

namespace Modules\RoleRewards\Providers;

use Illuminate\Support\ServiceProvider;

class RoleRewardsServiceProvider extends ServiceProvider
{
    /**
     * @var string $moduleName
     */
    protected $moduleName = 'RoleRewards';

    /**
     * @var string $moduleNameLower
     */
    protected $moduleNameLower = 'rolerewards';

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
        self::registerHandleActions();
        \Illuminate\Support\Facades\Event::listen(\App\Events\Admin\AdminUserDeleting::class, \Modules\RoleRewards\Listeners\RevokeRewardsOfDeletedAdminUserRoles::class);
        \Illuminate\Support\Facades\Event::listen(\App\Events\Admin\AdminRoleDeleting::class, \Modules\RoleRewards\Listeners\RevokeRewardsOfDeletedRole::class);
    }

    /** Handle-action allow-list entries this feature owns (HandleActionPolicy keeps only the base's own). */
    public static function registerHandleActions(): void
    {
        \App\Admin\Support\HandleActionRegistry::register('agencies', [
            'actions' => [
                \Modules\RoleRewards\Actions\DeleteRoleReward::class => ['models' => [\Modules\RoleRewards\Entities\RoleReward::class], 'permissions' => null],
            ],
            'deletePermissions' => [
                \Modules\RoleRewards\Entities\RoleReward::class => 'roles-reward',
                \Modules\RoleRewards\Entities\VUserHistoryReward::class => 'user-reward',
            ],
        ]);
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');
        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/' . $this->moduleNameLower);

        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (\Config::get('view.paths') as $path) {
            if (is_dir($path . '/modules/' . $this->moduleNameLower)) {
                $paths[] = $path . '/modules/' . $this->moduleNameLower;
            }
        }
        return $paths;
    }
}
