<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\smarty;

use PHPUnit\Framework\Attributes\DataProvider;
use yii\base\InvalidConfigException;
use yii\base\Theme;
use yii\smarty\ViewRenderer;
use yii\web\Controller;
use yii\web\View;

final class ExtensionTest extends TestCase
{
    /** @param array<string, mixed> $params */
    private function render(string $source, array $params = []): string
    {
        return (new ViewRenderer())->render($this->view, 'string:' . $source, $params);
    }

    public function testRelativeAndAbsoluteUrls(): void
    {
        $this->app->urlManager->enablePrettyUrl = true;
        $this->app->urlManager->showScriptName = false;
        self::assertSame(
            '/article/view?id=42 https://example.test/article/view?id=42',
            $this->render('{path route="/article/view" id=42} {url route="/article/view" id=42}'),
        );
    }

    public function testPageSettings(): void
    {
        $controller = new Controller('article', $this->app);
        $this->app->controller = $controller;
        $theme = new Theme(['basePath' => '@app/views']);
        $this->render('{set title="News" theme=$theme layout="reader"}', ['theme' => $theme]);
        self::assertSame('News', $this->view->title);
        self::assertSame($theme, $this->view->theme);
        self::assertSame('reader', $controller->layout);
    }

    public function testMetadata(): void
    {
        $this->render(<<<'TPL'
            {title}News — {$app->name}{/title}
            {meta name="robots" content="noindex"}
            {meta name="description" content="Old"}
            {description}  Today's
                top stories  {/description}
            TPL);
        self::assertSame('News — ' . $this->app->name, $this->view->title);
        self::assertSame('<meta name="robots" content="noindex">', $this->view->metaTags['robots']);
        self::assertSame('<meta name="description" content="Today&#039;s top stories">', $this->view->metaTags['description']);
    }

    public function testJavaScriptExpressionIsEncodedWithoutQuotes(): void
    {
        self::assertSame(
            '{"click":onClick}',
            $this->render(<<<'TPL'
                {use class='yii\helpers\Json'}{js expression="onClick" assign="handler"}{Json::encode(['click' => $handler])}
                TPL),
        );
    }

    public function testAssetPositionsAndKeys(): void
    {
        $this->render(<<<'TPL'
            {registerJsFile url="/app.js" position="POS_HEAD" key="app"}
            {registerJsFile url="/footer.js" position="UNKNOWN" key="footer"}
            {registerCssFile url="/print.css" media="print" key="print"}
            {registerJs position="POS_END" key="start"}start();{/registerJs}
            TPL);
        self::assertSame('<script src="/app.js"></script>', $this->view->jsFiles[View::POS_HEAD]['app']);
        self::assertSame('<script src="/footer.js"></script>', $this->view->jsFiles[View::POS_END]['footer']);
        self::assertStringContainsString('href="/print.css"', $this->view->cssFiles['print']);
        self::assertStringContainsString('media="print"', $this->view->cssFiles['print']);
        self::assertSame('start();', $this->view->js[View::POS_END]['start']);
    }

    #[DataProvider('invalidTags')]
    public function testInvalidTagReportsOneNoticeAndContinues(string $tag, string $message): void
    {
        $notices = [];
        set_error_handler(static function (int $severity, string $text) use (&$notices): bool {
            $notices[] = $text;
            return true;
        }, E_USER_NOTICE);
        try {
            $output = $this->render("before{$tag}after");
        } finally {
            restore_error_handler();
        }
        self::assertSame([$message], $notices);
        self::assertSame('beforeafter', $output);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidTags(): iterable
    {
        yield 'path' => ['{path}', "path: missing 'route' parameter"];
        yield 'url' => ['{url}', "url: missing 'route' parameter"];
        yield 'class' => ['{use type="block"}', "use: missing 'class' parameter"];
        yield 'setting' => ['{set unsupported=true}', 'set: Unsupported parameter attribute'];
        yield 'expression' => ['{js assign="handler"}', "js: missing 'expression' parameter"];
        yield 'assignment' => ['{js expression="onClick"}', "js: missing 'assign' parameter"];
        yield 'script' => ['{registerJsFile}', "registerJsFile: missing 'url' parameter"];
        yield 'stylesheet' => ['{registerCssFile}', "registerCssFile: missing 'url' parameter"];
    }

    public function testAliasedImportWithNoCacheFlag(): void
    {
        $output = $this->render(
            '{use class="yii\helpers\Html" as="H" nocache}{H::encode($label)}',
            ['label' => '<News>'],
        );
        self::assertSame('&lt;News&gt;', $output);
    }

    public function testNonWidgetImport(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage('must extend');
        $this->render('{use class="yii\helpers\Html" type="block"}');
    }

    public function testMetadataRequiresWebView(): void
    {
        $this->app->set('view', new \yii\base\View());
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage('requires a web view');
        $this->render('{meta name="robots" content="noindex"}');
    }

    public function testLayoutRequiresController(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage('requires a controller');
        $this->render('{set layout="reader"}');
    }
}
