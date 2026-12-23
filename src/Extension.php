<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\smarty;

use Smarty\Smarty;
use Smarty\Template;
use Yii;
use yii\helpers\ArrayHelper;
use yii\helpers\StringHelper;
use yii\helpers\Url;
use yii\web\JsExpression;
use yii\web\View;

/**
 * Extension provides Yii-specific syntax for Smarty templates.
 *
 * @author Alexander Makarov <sam@rmcreative.ru>
 * @author Henrik Maier <hwmaier@gmail.com>
 */
class Extension
{
    public function __construct(
        protected ViewRenderer $viewRenderer,
        protected Smarty $smarty,
    ) {
        $smarty->registerPlugin('function', 'path', [$this, 'functionPath']);
        $smarty->registerPlugin('function', 'url', [$this, 'functionUrl']);
        $smarty->registerPlugin('function', 'set', [$this, 'functionSet']);
        $smarty->registerPlugin('function', 'meta', [$this, 'functionMeta']);
        $smarty->registerPlugin('function', 'js', [$this, 'functionJs']);
        $smarty->registerPlugin('function', 'registerJsFile', [$this, 'functionRegisterJsFile']);
        $smarty->registerPlugin('function', 'registerCssFile', [$this, 'functionRegisterCssFile']);
        $smarty->registerPlugin('block', 'title', [$this, 'blockTitle']);
        $smarty->registerPlugin('block', 'description', [$this, 'blockDescription']);
        $smarty->registerPlugin('block', 'registerJs', [$this, 'blockJavaScript']);
        $smarty->registerPlugin('block', 'registerCss', [$this, 'blockCss']);
        $smarty->registerPlugin('compiler', 'use', [$this, 'compilerUse']);
        $smarty->registerPlugin('modifier', 'void', [$this, 'modifierVoid']);
    }

    /**
     * Smarty template function to get relative URL for using in links
     *
     * Usage is the following:
     *
     * {path route='blog/view' alias=$post.alias user=$user.id}
     *
     * where route is Yii route and the rest of parameters are passed as is.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     *
     * @return string
     */
    public function functionPath(array $params, Template $template): string
    {
        if (!isset($params['route'])) {
            trigger_error("path: missing 'route' parameter");
            return '';
        }

        array_unshift($params, $params['route']);
        unset($params['route']);

        return Url::to($params);
    }

    /**
     * Smarty template function to get absolute URL for using in links
     *
     * Usage is the following:
     *
     * {url route='blog/view' alias=$post.alias user=$user.id}
     *
     * where route is Yii route and the rest of parameters are passed as is.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     *
     * @return string
     */
    public function functionUrl(array $params, Template $template): string
    {
        if (!isset($params['route'])) {
            trigger_error("url: missing 'route' parameter");
            return '';
        }

        array_unshift($params, $params['route']);
        unset($params['route']);

        return Url::to($params, true);
    }

    /**
     * Smarty compiler function plugin
     * Usage is the following:
     *
     * {use class="app\assets\AppAsset"}
     * {use class="yii\helpers\Html"}
     * {use class='yii\widgets\ActiveForm' type='block'}
     * {use class='@app\widgets\MyWidget' as='my_widget' type='function'}
     *
     * Supported attributes: class, as, type. Type defaults to 'static'.
     *
     * @param array{class?: string, as?: string, type?: string, nocache?: bool} $params
     * @return string
     * @note Even though this method is public it should not be called directly.
     */
    public function compilerUse(array $params, Smarty $smarty): string
    {
        if (!isset($params['class'])) {
            trigger_error("use: missing 'class' parameter");
            return '';
        }
        // Smarty passes quoted expressions alongside boolean compiler flags such as nocache.
        $class = trim($params['class'], "'\"");
        $alias = isset($params['as']) ? trim($params['as'], "'\"") : StringHelper::basename($class);
        $type = trim($params['type'] ?? 'static', "'\"");

        if ($type !== 'block' && $type !== 'function') {
            $smarty->registerClass($alias, $class);
            return '';
        }

        // Compiled templates must also work in a new request without running the compiler.
        ViewRenderer::registerWidget($smarty, $type, $alias, $class);
        $arguments = var_export([$type, $alias, $class], true);

        return "<?php \\yii\\smarty\\ViewRenderer::registerWidget(\$_smarty_tpl->getSmarty(), ...$arguments); ?>";
    }

    /**
     * Smarty modifier plugin
     * Converts any output to void
     * @param mixed $arg
     * @note Even though this method is public it should not be called directly.
     */
    public function modifierVoid(mixed $arg): void
    {
    }

    /**
     * Smarty function plugin
     * Usage is the following:
     *
     * {set title="My Page"}
     * {set theme="frontend"}
     * {set layout="main.tpl"}
     *
     * Supported attributes: title, theme, layout
     *
     * @param array<string, mixed> $params
     * @param Template $template
     * @note Even though this method is public it should not be called directly.
     */
    public function functionSet(array $params, Template $template): void
    {
        if (isset($params['title'])) {
            $template->getTemplateVars('this')->title = $this->webView()->title = ArrayHelper::remove($params, 'title');
        }
        if (isset($params['theme'])) {
            $template->getTemplateVars('this')->theme = $this->webView()->theme = ArrayHelper::remove($params, 'theme');
        }
        if (isset($params['layout'])) {
            $controller = Yii::$app->controller ?? throw new \yii\base\InvalidConfigException('Setting a layout requires a controller.');
            $controller->layout = ArrayHelper::remove($params, 'layout');
        }

        // We must have consumed all allowed parameters now, otherwise raise error
        if (!empty($params)) {
            trigger_error('set: Unsupported parameter attribute');
        }
    }

    /**
     * Smarty function plugin
     * Usage is the following:
     *
     * {meta keywords="Yii,PHP,Smarty,framework"}
     *
     * Supported attributes: any; all attributes are passed as
     * parameter array to Yii's registerMetaTag function.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     * @note Even though this method is public it should not be called directly.
     */
    public function functionMeta(array $params, Template $template): void
    {
        $key = $params['name'] ?? null;

        $this->webView()->registerMetaTag($params, $key);
    }

    /**
     * Smarty template function to instantiate JsExpression
     *
     * Usage is the following:
     *
     * {js assign='expr' expression='function(){alert('expression');}}'}
     *
     * @param array<string, mixed> $params
     * @param Template $template
     *
     * @since 2.0.9
     */
    public function functionJs(array $params, Template $template): void
    {
        if (!isset($params['expression'])) {
            trigger_error("js: missing 'expression' parameter");
            return;
        }

        if (!isset($params['assign'])) {
            trigger_error("js: missing 'assign' parameter");
            return;
        }

        $template->assign($params['assign'], new JsExpression($params['expression']));
    }

    /**
     * Smarty block function plugin
     * Usage is the following:
     *
     * {title} Web Site Login {/title}
     *
     * Supported attributes: none.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     * @note Even though this method is public it should not be called directly.
     */
    public function blockTitle(array $params, ?string $content, Template $template, bool &$repeat): void
    {
        if ($content !== null) {
            $this->webView()->title = $content;
        }
    }

    /**
     * Smarty block function plugin
     * Usage is the following:
     *
     * {description}
     *     The text between the opening and closing tags is added as
     *     meta description tag to the page output.
     * {/description}
     *
     * Supported attributes: none.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     * @note Even though this method is public it should not be called directly.
     */
    public function blockDescription(array $params, ?string $content, Template $template, bool &$repeat): void
    {
        if ($content !== null) {
            // Clean-up whitespace and newlines
            $content = preg_replace('/\s+/', ' ', trim($content));

            $this->webView()->registerMetaTag([
                'name' => 'description',
                'content' => $content
            ], 'description');
        }
    }

    /**
     * Smarty function plugin
     * Usage is the following:
     *
     * {registerJsFile url='https://maps.google.com/maps/api/js?sensor=false' position='POS_END'}
     *
     * Supported attributes: url, key, depends, position and valid HTML attributes for the script tag.
     * Refer to Yii documentation for details.
     * The position attribute is passed as text without the class prefix.
     * Default is 'POS_END'.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     * @note Even though this method is public it should not be called directly.
     */
    public function functionRegisterJsFile(array $params, Template $template): void
    {
        if (!isset($params['url'])) {
            trigger_error("registerJsFile: missing 'url' parameter");
            return;
        }

        $url = ArrayHelper::remove($params, 'url');
        $key = ArrayHelper::remove($params, 'key', null);
        if (isset($params['position'])) {
            $params['position'] = $this->getViewConstVal($params['position'], View::POS_END);
        }

        $this->webView()->registerJsFile($url, $params, $key);
    }

    /**
     * Smarty block function plugin
     * Usage is the following:
     *
     * {registerJs key='show' position='POS_LOAD'}
     *     $("span.show").replaceWith('<div class="show">');
     * {/registerJs}
     *
     * Supported attributes: key, position. Refer to Yii documentation for details.
     * The position attribute is passed as text without the class prefix.
     * Default is 'POS_READY'.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     * @note Even though this method is public it should not be called directly.
     */
    public function blockJavaScript(array $params, ?string $content, Template $template, bool &$repeat): void
    {
        if ($content !== null) {
            $key = $params['key'] ?? null;
            $position = $params['position'] ?? null;

            $this->webView()->registerJs(
                $content,
                $this->getViewConstVal($position, View::POS_READY),
                $key
            );
        }
    }

    /**
     * Smarty function plugin
     * Usage is the following:
     *
     * {registerCssFile url='@assets/css/normalizer.css'}
     *
     * Supported attributes: url, key, depends and valid HTML attributes for the link tag.
     * Refer to Yii documentation for details.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     * @note Even though this method is public it should not be called directly.
     */
    public function functionRegisterCssFile(array $params, Template $template): void
    {
        if (!isset($params['url'])) {
            trigger_error("registerCssFile: missing 'url' parameter");
            return;
        }

        $url = ArrayHelper::remove($params, 'url');
        $key = ArrayHelper::remove($params, 'key', null);

        $this->webView()->registerCssFile($url, $params, $key);
    }

    /**
     * Smarty block function plugin
     * Usage is the following:
     *
     * {registerCss}
     * div.header {
     *     background-color: #3366bd;
     *     color: white;
     * }
     * {/registerCss}
     *
     * Supported attributes: key and valid HTML attributes for the style tag.
     * Refer to Yii documentation for details.
     *
     * @param array<string, mixed> $params
     * @param Template $template
     * @note Even though this method is public it should not be called directly.
     */
    public function blockCss(array $params, ?string $content, Template $template, bool &$repeat): void
    {
        if ($content !== null) {
            $key = $params['key'] ?? null;

            $this->webView()->registerCss($content, $params, $key);
        }
    }

    /**
     * Helper function to convert a textual constant identifier to a View class
     * integer constant value.
     *
     * @param string|null $string Constant identifier name
     * @param int $default Default value
     * @return mixed
     */
    protected function getViewConstVal(?string $string, int $default): mixed
    {
        $constant = View::class . '::' . $string;

        return defined($constant) ? constant($constant) : $default;
    }

    private function webView(): View
    {
        $view = Yii::$app?->getView();
        if (!$view instanceof View) {
            throw new \yii\base\InvalidConfigException('This Smarty tag requires a web view.');
        }

        return $view;
    }
}
