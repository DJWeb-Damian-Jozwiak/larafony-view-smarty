<?php

declare(strict_types=1);

namespace Larafony\View\Smarty;

use Larafony\Framework\Core\Contracts\Arrayable;
use Larafony\Framework\View\Contracts\RendererContract;
use Larafony\Framework\View\Engines\BaseAdapter;
use Larafony\Framework\Web\Application;
use Larafony\Framework\Web\Config;
use Larafony\View\Smarty\Plugins\LarafonyPlugins;
use Smarty\Smarty;

/**
 * Smarty renderer for Larafony.
 *
 * Implements the framework {@see RendererContract}, so the whole view layer -
 * `Controller::render()`, `ViewManager`, `View` and its events - keeps working
 * unchanged while templates are compiled by Smarty.
 *
 * Templates are addressed with the very same dot notation the Blade adapter uses,
 * so `notes.index` resolves to `<template_path>/notes/index.tpl`.
 */
class SmartyAdapter extends BaseAdapter implements RendererContract
{
    public const string DEFAULT_EXTENSION = '.tpl';

    public private(set) Smarty $smarty;

    /**
     * @param array<string, mixed> $options escape_html, caching, cache_lifetime,
     *                                      force_compile, compile_check, debugging
     */
    public function __construct(
        private readonly string $template_path,
        string $cache_path,
        public readonly string $extension = self::DEFAULT_EXTENSION,
        array $options = [],
    ) {
        // Smarty needs two writable directories - one for compiled templates and one for
        // cached output - while the contract hands over a single cache path, so both live
        // as sub-directories of it.
        $cache_path = $cache_path === '' ? sys_get_temp_dir() . '/larafony-smarty' : $cache_path;

        $this->smarty = new Smarty();
        $this->smarty->setTemplateDir($this->template_path);
        $this->smarty->setCompileDir($cache_path . '/compile');
        $this->smarty->setCacheDir($cache_path . '/cache');

        $this->applyOptions($options);

        new LarafonyPlugins()->register($this->smarty);
    }

    /**
     * @param string $template Template name in dot notation (`notes.index`) or a plain path
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        // Passing the data to the template object instead of assigning it on the Smarty
        // instance keeps each render isolated - no variable leaks between two views.
        return $this->smarty->createTemplate($this->normalize($template), $data)->fetch();
    }

    public static function buildDefault(): self
    {
        $config = self::toArray(Config::get('views.engines.smarty'));
        $paths = self::toArray($config['paths'] ?? null);
        $options = self::toArray($config['options'] ?? null);

        $base_path = Application::instance()->base_path ?? getcwd() ?: '';

        return new self(
            self::stringOr($paths['template_path'] ?? null, $base_path . '/resources/views/smarty'),
            self::stringOr($paths['cache_path'] ?? null, $base_path . '/storage/cache/smarty'),
            self::stringOr($config['extension'] ?? null, self::DEFAULT_EXTENSION),
            $options,
        );
    }

    /**
     * Drops both the compiled templates and the cached output. Smarty knows its own
     * directory layout, so it is asked to clean up first; the recursive sweep then
     * removes whatever is left below the given path.
     */
    public function clearCache(string $cache_path): void
    {
        $this->smarty->clearCompiledTemplate();
        $this->smarty->clearAllCache();

        if (! is_dir($cache_path)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($cache_path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
    }

    /**
     * Expose a PHP callable as a Smarty function: `{money cents=$order->total}`.
     */
    public function addFunction(string $name, callable $callable): self
    {
        $this->smarty->registerPlugin(Smarty::PLUGIN_FUNCTION, $name, $callable);

        return $this;
    }

    /**
     * Expose a PHP callable as a Smarty modifier: `{$note->title|excerpt}`.
     */
    public function addModifier(string $name, callable $callable): self
    {
        $this->smarty->registerPlugin(Smarty::PLUGIN_MODIFIER, $name, $callable);

        return $this;
    }

    /**
     * Assign a variable at the Smarty level - it is inherited by every rendered
     * template, while per-render data still wins on a name clash.
     */
    public function addGlobal(string $name, mixed $value): self
    {
        $this->smarty->assign($name, $value);

        return $this;
    }

    /**
     * Register an additional template directory, optionally under a Smarty key
     * (`{include file="[admin]menu.tpl"}`).
     */
    public function addPath(string $path, ?string $key = null): self
    {
        $this->smarty->addTemplateDir($path, $key);

        return $this;
    }

    public function exists(string $template): bool
    {
        return $this->smarty->templateExists($this->normalize($template));
    }

    private function normalize(string $template): string
    {
        if (str_ends_with($template, $this->extension)) {
            return $template;
        }

        return str_replace('.', '/', $template) . $this->extension;
    }

    /**
     * @param array<array-key, mixed> $options
     */
    private function applyOptions(array $options): void
    {
        // Auto-escaping is off in Smarty by default; Larafony turns it on so that
        // templates behave like Blade's `{{ }}` and Twig's default escaping.
        $this->smarty->setEscapeHtml((bool) ($options['escape_html'] ?? true));
        $this->smarty->setCaching(
            ($options['caching'] ?? false) === false ? Smarty::CACHING_OFF : Smarty::CACHING_LIFETIME_CURRENT,
        );

        if (isset($options['cache_lifetime'])) {
            $this->smarty->setCacheLifetime((int) $options['cache_lifetime']);
        }

        if (isset($options['force_compile'])) {
            $this->smarty->setForceCompile((bool) $options['force_compile']);
        }

        if (isset($options['compile_check'])) {
            $this->smarty->setCompileCheck(
                $options['compile_check'] ? Smarty::COMPILECHECK_ON : Smarty::COMPILECHECK_OFF,
            );
        }

        if (isset($options['debugging'])) {
            $this->smarty->setDebugging((bool) $options['debugging']);
        }
    }

    private static function stringOr(mixed $value, string $default): string
    {
        return is_string($value) && $value !== '' ? $value : $default;
    }

    /**
     * Config values coming from the framework DotContainer may be ArrayObject instances.
     *
     * @return array<array-key, mixed>
     */
    private static function toArray(mixed $value): array
    {
        return match (true) {
            $value instanceof \ArrayObject => $value->getArrayCopy(),
            $value instanceof Arrayable => $value->toArray(),
            is_array($value) => $value,
            default => [],
        };
    }
}
