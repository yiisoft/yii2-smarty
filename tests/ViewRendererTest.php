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
use yii\base\Widget;
use yii\helpers\Html;
use yii\smarty\ViewRenderer;
use yii\web\Controller;
use yii\web\View;
use yiiunit\smarty\data\Singer;
use yiiunit\smarty\widgets\DemoWidget;

final class ViewRendererTest extends TestCase
{
    public function testNoParams(): void
    {
        $view = $this->view;
        $content = $view->renderFile('@yiiunit/smarty/views/simple.tpl');

        self::assertSame('simple view without parameters.', $content);
    }

    public function testRender(): void
    {
        $view = $this->view;
        $content = $view->renderFile('@yiiunit/smarty/views/view.tpl', ['param' => 'Hello World!']);

        self::assertSame('test view Hello World!.', $content);
    }

    public function testLayoutAssets(): void
    {
        $view = $this->view;
        $content = $view->renderFile('@yiiunit/smarty/views/layout.tpl');

        self::assertMatchesRegularExpression('#<script src="/assets/[0-9a-z]+/jquery\\.js"></script>\s*</body>#', $content);
    }

    public function testChangeTitle(): void
    {
        $view = $this->view;
        $view->title = 'Original title';

        $content = $view->renderFile('@yiiunit/smarty/views/changeTitle.tpl');
        self::assertStringContainsString('New title', $content);
        self::assertStringNotContainsString('Original title', $content);
    }

    public function testForm(): void
    {
        $view = $this->view;
        $model = new Singer(['firstName' => 'Ella']);
        $content = $view->renderFile('@yiiunit/smarty/views/form.tpl', ['model' => $model]);
        self::assertMatchesRegularExpression('#<form id="login-form" class="form-horizontal" action="/form-handler" method="post">.*?</form>#s', $content);
        self::assertStringContainsString('name="Singer[firstName]"', $content);
        self::assertStringContainsString('value="Ella"', $content);
    }

    #[DataProvider('inheritedTemplates')]
    public function testInheritance(string $name): void
    {
        $content = $this->view->renderFile("@yiiunit/smarty/views/$name.tpl");
        self::assertStringContainsString("Hello, I'm inheritance test!", $content);
        self::assertStringContainsString("$name block", $content);
        self::assertStringNotContainsString('extends1 block', $content);
    }

    /** @return iterable<string, array{string}> */
    public static function inheritedTemplates(): iterable
    {
        yield 'second template' => ['extends2'];
        yield 'third template' => ['extends3'];
    }

    public function testUse(): void
    {
        $view = $this->view;
        $content = $view->renderFile('@yiiunit/smarty/views/use.tpl');
        self::assertStringContainsString('<form id="', $content);
        self::assertStringContainsString('<ul class="', $content);
    }

    public function testInheritedUse(): void
    {
        $view = $this->view;
        $content = $view->renderFile('@yiiunit/smarty/views/use.tpl');
        $layout = $view->renderFile('@yiiunit/smarty/views/extended-layout.tpl', ['content' => $content]);
        self::assertStringContainsString('<!DOCTYPE html>', $layout);
        self::assertStringContainsString('<div class="menu">', $layout);
        self::assertStringContainsString($content, $layout);
    }

    /**
     * @see https://github.com/yiisoft/yii2-smarty/issues/23
     */
    public function testCompiledWidgetIsRegisteredOnFreshRenderer(): void
    {
        $first = $this->view->renderFile('@yiiunit/smarty/views/issue23_t1.tpl');
        $second = $this->view->renderFile('@yiiunit/smarty/views/issue23_t2.tpl');
        self::assertStringContainsString('form1', $first);
        self::assertStringContainsString('form2', $second);
        self::assertStringContainsString('<form id="myid"', $second);

        $view = new View(['renderers' => ['tpl' => ViewRenderer::class]]);
        self::assertSame($second, $view->renderFile('@yiiunit/smarty/views/issue23_t2.tpl'));
    }

    public function testCustomSmartyDelimiters(): void
    {
        $renderer = new ViewRenderer(['smartyClass' => CustomSmarty::class]);
        self::assertSame('Hello Ella', $renderer->render($this->view, 'string:Hello [[$name]]', ['name' => 'Ella']));
    }

    public function testConfiguredWidgetsAndImports(): void
    {
        $renderer = new ViewRenderer([
            'widgets' => ['blocks' => ['Box' => DemoWidget::class], 'functions' => ['Item' => DemoWidget::class]],
            'imports' => ['H' => Html::class],
        ]);
        $output = $renderer->render($this->view, 'string:{Box}{H::encode($label)}{Item}{/Box}', ['label' => '<a>']);
        self::assertSame('&lt;a&gt;testtest', $output);
    }

    public function testPluginDirectories(): void
    {
        $this->app->controller = new Controller('site', $this->app);

        $renderer = new ViewRenderer(['pluginDirs' => ['@app/plugins', '//shared', '/site', 'local']]);
        $basePath = str_replace('\\', '/', __DIR__);
        self::assertSame([
            $basePath . '/plugins',
            $basePath . '/views/shared',
            $basePath . '/views/site',
            $basePath . '/views/local',
        ], str_replace('\\', '/', $renderer->pluginDirs));
        self::assertSame('ELLA', $renderer->render($this->view, 'string:{$name|shout}', ['name' => 'Ella']));
    }

    public function testFailedBlockPreservesParentWidget(): void
    {
        $renderer = new ViewRenderer(['widgets' => ['blocks' => ['Box' => DemoWidget::class]]]);
        $parent = DemoWidget::begin(['hidden' => true]);
        try {
            $renderer->render($this->view, 'string:{Box}{set layout="reader"}{/Box}', []);
            self::fail('A layout requires an active controller.');
        } catch (InvalidConfigException $e) {
            self::assertStringContainsString('requires a controller', $e->getMessage());
            self::assertSame([$parent], Widget::$stack);
        } finally {
            DemoWidget::end();
        }
    }

    public function testStrictConfigVariables(): void
    {
        $renderer = new ViewRenderer(['options' => ['error_unassigned' => true]]);
        $this->expectException(\Smarty\Exception::class);
        $this->expectExceptionMessage('Undefined variable brand');
        $renderer->render($this->view, 'string:{#brand#}', []);
    }

    public function testUnknownOption(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage('Unknown Smarty option: force_complie');
        new ViewRenderer(['options' => ['force_complie' => true]]);
    }

    public function testApplicationParamsAndTemplateOptions(): void
    {
        $this->app->params['brand'] = 'Yii';
        $renderer = new ViewRenderer(['options' => ['escape_html' => true, 'compile_check' => false]]);
        self::assertSame('Yii &lt;b&gt;', $renderer->render($this->view, 'string:{#brand#} {$name}', ['name' => '<b>']));
    }

    public function testMissingIncludedTemplate(): void
    {
        $this->expectException(\Smarty\Exception::class);
        $this->expectExceptionMessage('missing.tpl');
        (new ViewRenderer())->render($this->view, 'string:{include file="@app/views/missing.tpl"}', []);
    }

    public function testWidgetCannotReplaceUrlPlugin(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage("Smarty function 'url' is already registered.");
        (new ViewRenderer())->render(
            $this->view,
            'string:{use class="yii\widgets\Menu" type="function" as="url"}',
            [],
        );
    }

    public function testWidgetDefault(): void
    {
        $view = $this->view;
        $content = $view->renderFile('@yiiunit/smarty/views/widget-default.tpl');
        self::assertStringContainsString('<div class="widget">test</div>', $content);
    }

    public function testWidgetHidden(): void
    {
        $view = $this->view;
        $content = $view->renderFile('@yiiunit/smarty/views/widget-invalid.tpl');
        self::assertSame('<div class="widget"></div>', trim($content));
    }

    public function testRegisterBlocks(): void
    {
        $view = $this->view;
        $view->renderers['tpl'] = [
            'class' => '\yii\smarty\ViewRenderer',
            'options' => ['force_compile' => true]
        ];
        $content = $view->render('@yiiunit/smarty/views/register-blocks.tpl');
        $content = $view->renderFile('@yiiunit/smarty/views/layout-block.tpl', ['content' => $content]);
        $this->assertContainsWithoutLE('<script>jQuery(function ($) {
    console.log(\'test\');

});</script>', $content);
        $this->assertContainsWithoutLE('<style>    body {
        background-color: white;
    }
</style>', $content);
    }
}

final class CustomSmarty extends \Smarty\Smarty
{
    public function __construct()
    {
        parent::__construct();
        $this->setLeftDelimiter('[[');
        $this->setRightDelimiter(']]');
    }
}
