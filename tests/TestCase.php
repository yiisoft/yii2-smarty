<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yiiunit\smarty;

use yii\di\Container;
use yii\helpers\FileHelper;
use yii\web\View;
use yii\smarty\ViewRenderer;
use Yii;
use yii\web\Application;

/**
 * This is the base class for all yii framework unit tests.
 */
abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected Application $app;
    protected View $view;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->app = new Application([
            'id' => 'testapp',
            'basePath' => __DIR__,
            'vendorPath' => dirname(__DIR__) . '/vendor',
            'aliases' => [
                '@bower' => '@vendor/bower-asset',
                '@npm'   => '@vendor/npm-asset',
            ],
            'components' => [
                'assetManager' => ['basePath' => '@runtime/assets', 'baseUrl' => '/assets'],
                'request' => [
                    'cookieValidationKey' => 'wefJDF8sfdsfSDefwqdxj9oq',
                    'scriptFile' => __DIR__ . '/index.php',
                    'scriptUrl' => '/index.php',
                    'hostInfo' => 'https://example.test',
                ],
            ]
        ]);
        FileHelper::createDirectory(Yii::getAlias('@runtime/assets'));
        $this->view = new View(['renderers' => ['tpl' => ViewRenderer::class]]);
        $this->app->set('view', $this->view);
    }

    #[\Override]
    protected function tearDown(): void
    {
        FileHelper::removeDirectory(Yii::getAlias('@runtime/assets'));
        FileHelper::removeDirectory(Yii::getAlias('@runtime/Smarty'));
        Yii::$app = null;
        Yii::$container = new Container();
        parent::tearDown();
    }

    /**
     * Asserting two strings equality ignoring line endings
     */
    protected function assertContainsWithoutLE(string $needle, string $haystack): void
    {
        $needle = str_replace("\r\n", "\n", $needle);
        $haystack = str_replace("\r\n", "\n", $haystack);

        $this->assertStringContainsString($needle, $haystack);
    }
}
