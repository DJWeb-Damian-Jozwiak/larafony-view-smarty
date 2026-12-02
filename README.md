# Larafony Smarty Bridge

This package provides integration between Larafony Framework and [Smarty](https://www.smarty.net/) - the veteran PHP compiling template engine.

## Installation

```bash
composer require larafony/view-smarty
```

## Usage

Register the service provider in your `bootstrap.php`, **after** the framework `ViewServiceProvider`:

```php
use Larafony\Framework\View\ServiceProviders\ViewServiceProvider;
use Larafony\View\Smarty\ServiceProviders\SmartyServiceProvider;

$app->withServiceProviders([
    // ...
    ViewServiceProvider::class,
    SmartyServiceProvider::class,
]);
```

Add the engine to `config/views.php`:

```php
return [
    'default' => 'smarty',

    'engines' => [
        'smarty' => [
            'paths' => [
                'template_path' => __DIR__ . '/../resources/views/smarty',
                'cache_path' => __DIR__ . '/../storage/cache/smarty',
            ],
            'extension' => '.tpl',
            'options' => [
                'escape_html' => true,
                'caching' => false,
                'debugging' => false,
            ],
        ],
    ],
];
```

Smarty needs two writable directories - the bridge derives them from the single
`cache_path` handed over by the framework contract:
`cache_path/compile` for compiled templates and `cache_path/cache` for cached output.

### Basic operations

Controllers do not change at all - the bridge swaps the `RendererContract`
implementation, not the view API:

```php
use Larafony\Framework\Web\Controller;
use Larafony\Framework\Routing\Advanced\Attributes\Route;
use Psr\Http\Message\ResponseInterface;

final class NoteController extends Controller
{
    #[Route('/notes')]
    public function index(): ResponseInterface
    {
        // renders resources/views/smarty/notes/index.tpl
        return $this->render('notes.index', ['notes' => Note::all()]);
    }
}
```

```smarty
{* resources/views/smarty/notes/index.tpl *}
{extends file="layouts/app.tpl"}

{block name="content"}
    <ul>
        {foreach $notes as $note}
            <li><a href="{route name='notes.show' params=['id' => $note->id]}">{$note->title}</a></li>
        {/foreach}
    </ul>
{/block}
```

### Larafony helpers in templates

The bundled `LarafonyPlugins` exposes the framework helpers Blade offers as
directives:

| Smarty                                        | Blade equivalent |
|-----------------------------------------------|------------------|
| `{route name="notes.show" params=['id' => 1]}` | `@route`         |
| `{vite entrypoints=['resources/js/app.js']}`   | `@vite`          |
| `{config key="app.name"}`                      | `Config::get()`  |

### Escaping

Smarty ships with auto-escaping **off**. The bridge turns it **on** by default, so
`{$note->title}` behaves like Blade's `{{ }}` and Twig's default output. Use
`{$note->title nofilter}` for trusted HTML, or opt out globally:

```php
'options' => ['escape_html' => false],
```

### Extending the engine

```php
use Larafony\View\Smarty\SmartyAdapter;
use Larafony\Framework\Web\Application;

$smarty = Application::instance()->get(SmartyAdapter::class);

$smarty->addFunction('money', fn (array $p) => number_format($p['cents'] / 100, 2))
       ->addModifier('excerpt', fn (string $text) => substr($text, 0, 100))
       ->addGlobal('app_name', 'Larafony')
       ->addPath(__DIR__ . '/../resources/views/admin', 'admin'); // {include file="[admin]menu.tpl"}
```

The raw `Smarty\Smarty` instance is registered in the container as well, so it can be
type-hinted directly:

```php
public function index(\Smarty\Smarty $smarty): ResponseInterface { /* ... */ }
```

### Using both engines at once

`SmartyServiceProvider` overrides the default renderer, but the Blade renderer stays
registered under its alias, so a single controller can switch engines per action:

```php
use Larafony\Framework\Web\Application;

final class LegacyController extends Controller
{
    #[Route('/legacy')]
    public function legacy(): ResponseInterface
    {
        $blade = Application::instance()->get('view.renderer.blade');

        return $this->withRenderer($blade)->render('legacy.page');
    }
}
```

## Features

- **Drop-in renderer** - implements Larafony's `RendererContract`
- **Same view API** - `Controller::render()`, `ViewManager`, view events all keep working
- **Dot notation** - `notes.index` resolves to `notes/index.tpl`, exactly like Blade
- **Framework helpers** - `{route}`, `{vite}`, `{config}` available in every template
- **Escaping on by default** - secure output without touching a single template
- **Isolated renders** - per-render data never leaks into the next view
- **Compile & output cache** - both cleared by `clearCache()`

## Why use this bridge?

Larafony ships with its own Blade-compatible engine, but Smarty offers:

- A battle-tested engine with two decades of production use
- Output caching with lifetimes and cache ids, built in
- A designer-friendly syntax that non-PHP teams already know
- The obvious migration path for legacy applications moving to Larafony

## Learn How It's Built - From Scratch

Interested in **how Larafony is built step by step?**

Check out my full PHP 8.5 course, where I explain everything from architecture to implementation - no magic, just clean code.

Get it now at [masterphp.eu](https://masterphp.eu)

## License

MIT License. Larafony-view-smarty is open-sourced software licensed under the [MIT license](https://opensource.org/license/MIT).
