<?php

declare(strict_types=1);

namespace Larafony\View\Smarty\Tests\Plugins;

use Larafony\Framework\Config\ConfigBase;
use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\Http\Enums\HttpMethod;
use Larafony\Framework\Routing\Advanced\UrlGenerator;
use Larafony\Framework\Routing\Basic\Route;
use Larafony\Framework\Routing\Basic\RouteCollection;
use Larafony\Framework\Routing\Basic\RouteHandlerFactory;
use Larafony\Framework\Web\Application;
use Larafony\View\Smarty\Plugins\LarafonyPlugins;
use Larafony\View\Smarty\SmartyAdapter;
use PHPUnit\Framework\TestCase;

class LarafonyPluginsTest extends TestCase
{
    private string $tempDir;
    private Application $app;
    private SmartyAdapter $adapter;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/larafony_smarty_plugins_' . uniqid();
        mkdir($this->tempDir, 0777, true);

        Application::empty();
        $this->app = Application::instance(base_path: $this->tempDir);
        $this->app->set(ConfigContract::class, new ConfigBase($this->app));

        $this->adapter = new SmartyAdapter($this->tempDir, $this->tempDir . '/cache');
    }

    protected function tearDown(): void
    {
        Application::empty();
        $this->removeDirectory($this->tempDir);
    }

    private function removeDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $files = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }

    private function template(string $content): void
    {
        file_put_contents($this->tempDir . '/page.tpl', $content);
    }

    private function useLocalEnvironment(): void
    {
        /** @var ConfigBase $config */
        $config = $this->app->get(ConfigContract::class);
        $config->set('app', ['env' => 'local']);
    }

    private function registerNamedRoute(): void
    {
        $routes = new RouteCollection($this->app);
        $routes->addRoute(new Route(
            '/notes/<id>',
            HttpMethod::GET,
            static fn () => null,
            $this->app->get(RouteHandlerFactory::class),
            'notes.show',
        ));

        $this->app->set(UrlGenerator::class, new UrlGenerator($routes, 'https://larafony.test'));
    }

    public function testRoutePluginGeneratesUrl(): void
    {
        $this->registerNamedRoute();
        $this->template('{route name="notes.show" params=["id" => 7]}');

        $this->assertSame('/notes/7', $this->adapter->render('page'));
    }

    public function testRoutePluginGeneratesAbsoluteUrl(): void
    {
        $this->registerNamedRoute();
        $this->template('{route name="notes.show" params=["id" => 7] absolute=true}');

        $this->assertSame('https://larafony.test/notes/7', $this->adapter->render('page'));
    }

    public function testRoutePluginRequiresName(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LarafonyPlugins()->route([]);
    }

    public function testRoutePluginFailsWithoutRouteServiceProvider(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('RouteServiceProvider');

        new LarafonyPlugins()->route(['name' => 'notes.show']);
    }

    public function testConfigPluginReadsConfiguration(): void
    {
        /** @var ConfigBase $config */
        $config = $this->app->get(ConfigContract::class);
        $config->set('app', ['name' => 'Larafony']);

        $this->template('{config key="app.name"}');

        $this->assertSame('Larafony', $this->adapter->render('page'));
    }

    public function testConfigPluginReturnsDefaultForMissingKey(): void
    {
        $this->template('{config key="app.missing" default="fallback"}');

        $this->assertSame('fallback', $this->adapter->render('page'));
    }

    public function testConfigPluginRequiresKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new LarafonyPlugins()->config([]);
    }

    public function testVitePluginRendersUnescapedTags(): void
    {
        $this->useLocalEnvironment();
        $this->template('{vite entrypoints=["resources/js/app.js"]}');

        $result = $this->adapter->render('page');

        $this->assertStringContainsString('<script', $result);
        $this->assertStringNotContainsString('&lt;script', $result);
    }

    public function testVitePluginAcceptsSingleEntrypoint(): void
    {
        $this->useLocalEnvironment();

        $result = new LarafonyPlugins()->vite(['entry' => 'resources/js/app.js']);

        $this->assertStringContainsString('app.js', $result);
    }
}
