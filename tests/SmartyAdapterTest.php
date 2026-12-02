<?php

declare(strict_types=1);

namespace Larafony\View\Smarty\Tests;

use Larafony\Framework\View\Contracts\RendererContract;
use Larafony\View\Smarty\SmartyAdapter;
use PHPUnit\Framework\TestCase;
use Smarty\Exception;
use Smarty\Smarty;

class SmartyAdapterTest extends TestCase
{
    private string $tempDir;
    private string $cacheDir;
    private SmartyAdapter $adapter;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/larafony_smarty_test_' . uniqid();
        $this->cacheDir = $this->tempDir . '/cache';
        mkdir($this->tempDir, 0777, true);
        mkdir($this->cacheDir, 0777, true);

        $this->adapter = new SmartyAdapter($this->tempDir, $this->cacheDir);
    }

    protected function tearDown(): void
    {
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

    private function createTemplate(string $name, string $content): void
    {
        $path = $this->tempDir . '/' . $name;
        $directory = dirname($path);
        if (! is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($path, $content);
    }

    public function testImplementsRendererContract(): void
    {
        $this->assertInstanceOf(RendererContract::class, $this->adapter);
    }

    public function testRendersSimpleTemplate(): void
    {
        $this->createTemplate('test.tpl', '<h1>Hello World</h1>');

        $this->assertSame('<h1>Hello World</h1>', $this->adapter->render('test'));
    }

    public function testRendersVariables(): void
    {
        $this->createTemplate('greeting.tpl', 'Hello {$name}!');

        $this->assertSame('Hello Larafony!', $this->adapter->render('greeting', ['name' => 'Larafony']));
    }

    public function testResolvesDotNotationLikeBlade(): void
    {
        $this->createTemplate('notes/index.tpl', 'Notes: {$count}');

        $this->assertSame('Notes: 3', $this->adapter->render('notes.index', ['count' => 3]));
    }

    public function testAcceptsExplicitTemplateName(): void
    {
        $this->createTemplate('notes/index.tpl', 'explicit');

        $this->assertSame('explicit', $this->adapter->render('notes/index.tpl'));
    }

    public function testEscapesOutputByDefault(): void
    {
        $this->createTemplate('xss.tpl', '{$payload}');

        $result = $this->adapter->render('xss', ['payload' => '<script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('&lt;script&gt;', $result);
    }

    public function testEscapingCanBeDisabled(): void
    {
        $adapter = new SmartyAdapter($this->tempDir, $this->cacheDir, options: ['escape_html' => false]);
        $this->createTemplate('raw.tpl', '{$payload}');

        $this->assertSame('<b>bold</b>', $adapter->render('raw', ['payload' => '<b>bold</b>']));
    }

    public function testSupportsTemplateInheritance(): void
    {
        $this->createTemplate('layouts/app.tpl', '<html>{block name="content"}{/block}</html>');
        $this->createTemplate(
            'page.tpl',
            '{extends file="layouts/app.tpl"}{block name="content"}Body{/block}',
        );

        $this->assertSame('<html>Body</html>', $this->adapter->render('page'));
    }

    public function testSupportsLoops(): void
    {
        $this->createTemplate('list.tpl', '{foreach $items as $item}[{$item}]{/foreach}');

        $this->assertSame('[a][b][c]', $this->adapter->render('list', ['items' => ['a', 'b', 'c']]));
    }

    public function testDoesNotLeakVariablesBetweenRenders(): void
    {
        $this->createTemplate('first.tpl', '{$name}');
        $this->createTemplate('second.tpl', 'x{$name|default:""}x');

        $this->adapter->render('first', ['name' => 'Larafony']);

        $this->assertSame('xx', $this->adapter->render('second'));
    }

    public function testThrowsWhenTemplateDoesNotExist(): void
    {
        $this->expectException(Exception::class);

        $this->adapter->render('missing.template');
    }

    public function testExistsChecksTemplateAvailability(): void
    {
        $this->createTemplate('notes/index.tpl', 'x');

        $this->assertTrue($this->adapter->exists('notes.index'));
        $this->assertFalse($this->adapter->exists('notes.missing'));
    }

    public function testWritesCompiledTemplatesToCacheDirectory(): void
    {
        $this->createTemplate('cached.tpl', 'cached');
        $this->adapter->render('cached');

        $this->assertNotEmpty(glob($this->cacheDir . '/compile/*'));
    }

    public function testClearCacheRemovesCompiledTemplates(): void
    {
        $this->createTemplate('cached.tpl', 'cached');
        $this->adapter->render('cached');
        $this->assertNotEmpty(glob($this->cacheDir . '/compile/*'));

        $this->adapter->clearCache($this->cacheDir);

        $this->assertSame([], glob($this->cacheDir . '/*'));
    }

    public function testClearCacheIgnoresMissingDirectory(): void
    {
        $this->adapter->clearCache($this->tempDir . '/nope');

        $this->assertDirectoryDoesNotExist($this->tempDir . '/nope');
    }

    public function testFallsBackToSystemTempDirectoryWhenNoCachePathGiven(): void
    {
        $adapter = new SmartyAdapter($this->tempDir, '');
        $this->createTemplate('nocache.tpl', 'no cache');

        $this->assertSame('no cache', $adapter->render('nocache'));
        $this->assertStringStartsWith(sys_get_temp_dir(), (string) $adapter->smarty->getCompileDir());

        $adapter->clearCache(sys_get_temp_dir() . '/larafony-smarty');
    }

    public function testAddFunctionIsAvailableInTemplates(): void
    {
        $this->createTemplate('fn.tpl', '{money cents=1250}');
        $this->adapter->addFunction(
            'money',
            static fn (array $params) => number_format(((int) $params['cents']) / 100, 2),
        );

        $this->assertSame('12.50', $this->adapter->render('fn'));
    }

    public function testAddModifierIsAvailableInTemplates(): void
    {
        $this->createTemplate('modifier.tpl', '{$title|shout}');
        $this->adapter->addModifier('shout', static fn (string $value) => strtoupper($value));

        $this->assertSame('LARAFONY', $this->adapter->render('modifier', ['title' => 'Larafony']));
    }

    public function testAddGlobalIsAvailableInTemplates(): void
    {
        $this->createTemplate('global.tpl', '{$app_name}');
        $this->adapter->addGlobal('app_name', 'Larafony');

        $this->assertSame('Larafony', $this->adapter->render('global'));
    }

    public function testAddPathRegistersKeyedTemplateDirectory(): void
    {
        $adminDir = $this->tempDir . '/admin_views';
        mkdir($adminDir, 0777, true);
        file_put_contents($adminDir . '/menu.tpl', 'admin menu');

        $this->adapter->addPath($adminDir, 'admin');
        $this->createTemplate('dashboard.tpl', '{include file="[admin]menu.tpl"}');

        $this->assertSame('admin menu', $this->adapter->render('dashboard'));
    }

    public function testCustomExtensionIsRespected(): void
    {
        $adapter = new SmartyAdapter($this->tempDir, $this->cacheDir, '.html.tpl');
        $this->createTemplate('mail/welcome.html.tpl', 'Welcome');

        $this->assertSame('Welcome', $adapter->render('mail.welcome'));
    }

    public function testCachingOptionIsForwardedToSmarty(): void
    {
        $adapter = new SmartyAdapter($this->tempDir, $this->cacheDir, options: [
            'caching' => true,
            'cache_lifetime' => 120,
        ]);

        $this->assertSame(Smarty::CACHING_LIFETIME_CURRENT, $adapter->smarty->caching);
        $this->assertSame(120, $adapter->smarty->cache_lifetime);
    }

    public function testCachingIsDisabledByDefault(): void
    {
        $this->assertSame(Smarty::CACHING_OFF, $this->adapter->smarty->caching);
    }

    public function testDebuggingOptionIsForwardedToSmarty(): void
    {
        $adapter = new SmartyAdapter($this->tempDir, $this->cacheDir, options: ['debugging' => true]);

        $this->assertTrue($adapter->smarty->debugging);
    }

    public function testExposesSmartyInstance(): void
    {
        $this->assertInstanceOf(Smarty::class, $this->adapter->smarty);
    }
}
