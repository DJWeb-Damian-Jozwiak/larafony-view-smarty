<?php

declare(strict_types=1);

namespace Larafony\View\Smarty\Tests\ServiceProviders;

use Larafony\Framework\Config\ConfigBase;
use Larafony\Framework\Config\Contracts\ConfigContract;
use Larafony\Framework\View\Contracts\RendererContract;
use Larafony\Framework\View\ViewManager;
use Larafony\Framework\Web\Application;
use Larafony\View\Smarty\ServiceProviders\SmartyServiceProvider;
use Larafony\View\Smarty\SmartyAdapter;
use PHPUnit\Framework\TestCase;
use Smarty\Smarty;

class SmartyServiceProviderTest extends TestCase
{
    private string $tempDir;
    private Application $app;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/larafony_smarty_provider_' . uniqid();
        mkdir($this->tempDir . '/views', 0777, true);

        Application::empty();
        $this->app = Application::instance(base_path: $this->tempDir);

        $config = new ConfigBase($this->app);
        $config->set('views', [
            'default' => 'smarty',
            'engines' => [
                'smarty' => [
                    'paths' => [
                        'template_path' => $this->tempDir . '/views',
                        'cache_path' => $this->tempDir . '/cache',
                    ],
                ],
            ],
        ]);
        $this->app->set(ConfigContract::class, $config);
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

    public function testRegistersSmartyAsDefaultRenderer(): void
    {
        new SmartyServiceProvider()->register($this->app);

        $this->assertInstanceOf(SmartyAdapter::class, $this->app->get(RendererContract::class));
    }

    public function testRegistersAdapterUnderItsOwnClassAndAlias(): void
    {
        new SmartyServiceProvider()->register($this->app);

        $adapter = $this->app->get(SmartyAdapter::class);

        $this->assertInstanceOf(SmartyAdapter::class, $adapter);
        $this->assertSame($adapter, $this->app->get('view.renderer.smarty'));
        $this->assertSame($adapter, $this->app->get(RendererContract::class));
    }

    public function testRegistersRawSmartyInstance(): void
    {
        new SmartyServiceProvider()->register($this->app);

        /** @var SmartyAdapter $adapter */
        $adapter = $this->app->get(SmartyAdapter::class);

        $this->assertInstanceOf(Smarty::class, $this->app->get(Smarty::class));
        $this->assertSame($adapter->smarty, $this->app->get(Smarty::class));
    }

    public function testViewManagerUsesSmartyRenderer(): void
    {
        new SmartyServiceProvider()->register($this->app);

        /** @var ViewManager $manager */
        $manager = $this->app->get(ViewManager::class);

        $this->assertInstanceOf(SmartyAdapter::class, $manager->renderer);
    }

    public function testRendersThroughViewManager(): void
    {
        file_put_contents($this->tempDir . '/views/hello.tpl', 'Hello {$name}');
        new SmartyServiceProvider()->register($this->app);

        /** @var ViewManager $manager */
        $manager = $this->app->get(ViewManager::class);
        $view = $manager->make('hello', ['name' => 'Smarty']);

        $this->assertSame('Hello Smarty', (string) $view->render()->getBody());
    }

    public function testUsesConfiguredPaths(): void
    {
        new SmartyServiceProvider()->register($this->app);

        /** @var SmartyAdapter $adapter */
        $adapter = $this->app->get(SmartyAdapter::class);
        file_put_contents($this->tempDir . '/views/from-config.tpl', 'from config');

        $this->assertSame('from config', $adapter->render('from-config'));
    }

    public function testFallsBackToConventionalPathsWhenConfigIsMissing(): void
    {
        $this->app->set(ConfigContract::class, new ConfigBase($this->app));

        mkdir($this->tempDir . '/resources/views/smarty', 0777, true);
        file_put_contents($this->tempDir . '/resources/views/smarty/fallback.tpl', 'fallback');

        new SmartyServiceProvider()->register($this->app);

        /** @var SmartyAdapter $adapter */
        $adapter = $this->app->get(SmartyAdapter::class);

        $this->assertSame('fallback', $adapter->render('fallback'));
    }

    public function testBootRegistersProviderItself(): void
    {
        $provider = new SmartyServiceProvider();
        $provider->register($this->app);
        $provider->boot($this->app);

        $this->assertSame($provider, $this->app->get(SmartyServiceProvider::class));
    }
}
