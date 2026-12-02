<?php

declare(strict_types=1);

namespace Larafony\View\Smarty\ServiceProviders;

use Larafony\Framework\Container\Contracts\ContainerContract;
use Larafony\Framework\Container\ServiceProvider;
use Larafony\Framework\View\Contracts\RendererContract;
use Larafony\Framework\View\ViewManager;
use Larafony\View\Smarty\SmartyAdapter;
use Smarty\Smarty;

/**
 * Service provider for the Smarty view engine.
 *
 * Registers SmartyAdapter as the RendererContract implementation, replacing the
 * default BladeAdapter, and rebuilds the ViewManager around it so that every
 * `Controller::render()` call in the application is rendered by Smarty.
 *
 * Register it *after* the framework ViewServiceProvider:
 *
 * ```php
 * $app->withServiceProviders([
 *     ViewServiceProvider::class,
 *     SmartyServiceProvider::class,
 * ]);
 * ```
 *
 * The Blade renderer stays reachable under the `view.renderer.blade` alias, so
 * both engines can live side by side.
 */
class SmartyServiceProvider extends ServiceProvider
{
    public function providers(): array
    {
        return [
            RendererContract::class => SmartyAdapter::class,
        ];
    }

    public function register(ContainerContract $container): self
    {
        $adapter = SmartyAdapter::buildDefault();

        $container->set(RendererContract::class, $adapter);
        $container->set(SmartyAdapter::class, $adapter);
        $container->set('view.renderer.smarty', $adapter);
        $container->set(Smarty::class, $adapter->smarty);

        // Rebuild the ViewManager so Controller::render() goes through Smarty.
        $container->set(ViewManager::class, new ViewManager($adapter));

        return $this;
    }
}
