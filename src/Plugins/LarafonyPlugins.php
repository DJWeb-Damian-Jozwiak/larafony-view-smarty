<?php

declare(strict_types=1);

namespace Larafony\View\Smarty\Plugins;

use Larafony\Framework\Routing\Advanced\UrlGenerator;
use Larafony\Framework\View\Inertia\Vite;
use Larafony\Framework\Web\Application;
use Larafony\Framework\Web\Config;
use Smarty\Smarty;

/**
 * Makes the Larafony helpers that Blade exposes as directives available to Smarty
 * templates as plugins:
 *
 * ```smarty
 * <a href="{route name='notes.show' params=['id' => $note->id]}">{$note->title}</a>
 * {vite entrypoints=['resources/js/app.js']}
 * ```
 *
 * Every helper resolves its dependency lazily from the container, so the plugins can
 * be registered before the routing or config providers have booted.
 */
final class LarafonyPlugins
{
    public function register(Smarty $smarty): void
    {
        $smarty->registerPlugin(Smarty::PLUGIN_FUNCTION, 'route', $this->route(...));
        $smarty->registerPlugin(Smarty::PLUGIN_FUNCTION, 'vite', $this->vite(...));
        $smarty->registerPlugin(Smarty::PLUGIN_FUNCTION, 'config', $this->config(...));
    }

    /**
     * `{route name="notes.show" params=['id' => 7] absolute=true}`
     *
     * @param array<string, mixed> $params
     */
    public function route(array $params): string
    {
        $name = $params['name'] ?? throw new \InvalidArgumentException(
            'The route plugin requires a "name" attribute.',
        );

        $container = Application::instance();

        if (! $container->has(UrlGenerator::class)) {
            throw new \RuntimeException(
                'The route plugin requires the RouteServiceProvider to be registered.',
            );
        }

        /** @var UrlGenerator $generator */
        $generator = $container->get(UrlGenerator::class);
        $parameters = $params['params'] ?? [];

        return $generator->route(
            (string) $name,
            is_array($parameters) ? $parameters : [],
            (bool) ($params['absolute'] ?? false),
        );
    }

    /**
     * `{vite entrypoints=['resources/js/app.js']}`
     *
     * @param array<string, mixed> $params
     */
    public function vite(array $params): string
    {
        $entrypoints = $params['entrypoints'] ?? $params['entry'] ?? [];
        $entrypoints = is_array($entrypoints) ? $entrypoints : [$entrypoints];

        return new Vite(Application::instance())->render(array_map(strval(...), $entrypoints));
    }

    /**
     * `{config key="app.name" default="Larafony"}`
     *
     * @param array<string, mixed> $params
     */
    public function config(array $params): mixed
    {
        $key = $params['key'] ?? throw new \InvalidArgumentException(
            'The config plugin requires a "key" attribute.',
        );

        return Config::get((string) $key, $params['default'] ?? null);
    }
}
