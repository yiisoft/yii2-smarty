<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

namespace yii\smarty;

use Yii;
use Smarty\Extension\BCPluginsAdapter;
use Smarty\Smarty;
use Smarty\Template;
use yii\base\View;
use yii\base\Widget;
use yii\base\ViewRenderer as BaseViewRenderer;
use yii\base\InvalidConfigException;
use yii\helpers\ArrayHelper;

/**
 * SmartyViewRenderer allows you to use Smarty templates in views.
 *
 * @author Alexander Makarov <sam@rmcreative.ru>
 * @author Henrik Maier <hwmaier@gmail.com>
 * @since 2.0
 */
class ViewRenderer extends BaseViewRenderer
{
    /**
     * @var string the directory or path alias pointing to where Smarty cache will be stored.
     */
    public string $cachePath = '@runtime/Smarty/cache';
    /**
     * @var string the directory or path alias pointing to where Smarty compiled templates will be stored.
     */
    public string $compilePath = '@runtime/Smarty/compile';
    /**
     * @var list<string> Add additional directories to Smarty's search path for plugins.
     */
    public array $pluginDirs = [];
    /**
     * @var array<string, string> Class imports similar to the use tag
     */
    public array $imports = [];
    /**
     * @var array{functions?: array<string, class-string<Widget>>, blocks?: array<string, class-string<Widget>>} Widget declarations
     */
    public array $widgets = ['functions' => [], 'blocks' => []];
    /**
     * @var array<string, mixed> additional Smarty options
     * @see https://www.smarty.net/docs/en/api.variables.tpl
     */
    public array $options = [];
    /**
     * @var string extension class name
     */
    public string $extensionClass = Extension::class;
    /**
     * @var class-string<Smarty> The Smarty class
     * @since 2.0.7
     */
    public string $smartyClass = Smarty::class;

    /**
     * @var Smarty The Smarty object used for rendering
     */
    protected Smarty $smarty;


    /**
     * Instantiates and configures the Smarty object.
     */
    #[\Override]
    public function init(): void
    {
        $this->smarty = new $this->smartyClass();

        $this->smarty->setCompileDir(Yii::getAlias($this->compilePath));
        $this->smarty->setCacheDir(Yii::getAlias($this->cachePath));

        foreach ($this->options as $key => $value) {
            $setter = 'set' . str_replace('_', '', $key);
            if (is_callable([$this->smarty, $setter])) {
                $this->smarty->$setter($value);
            } elseif (array_key_exists($key, get_object_vars($this->smarty))) {
                $this->smarty->$key = $value;
            } else {
                throw new InvalidConfigException("Unknown Smarty option: $key");
            }
        }

        $this->smarty->addTemplateDir([
            $this->viewDirectory(),
            $this->application()->getViewPath(),
        ]);

        // Add additional plugin dirs from configuration array, apply Yii's dir convention
        $plugins = new BCPluginsAdapter($this->smarty);
        foreach ($this->pluginDirs as $key => $dir) {
            $this->pluginDirs[$key] = $this->resolveTemplateDir($dir);
            $plugins->loadPluginsFromDir(rtrim($this->pluginDirs[$key], '/\\') . DIRECTORY_SEPARATOR);
        }

        foreach ($this->imports as $tag => $class) {
            $this->smarty->registerClass($tag, $class);
        }
        foreach (['block', 'function'] as $type) {
            foreach ($this->widgets[$type . 's'] ?? [] as $tag => $class) {
                self::registerWidget($this->smarty, $type, $tag, $class);
            }
        }

        new $this->extensionClass($this, $this->smarty);

        $this->smarty->registerDefaultTemplateHandler([$this, 'aliasHandler']);
    }

    private function application(): \yii\base\Application
    {
        return Yii::$app ?? throw new InvalidConfigException('Smarty requires a Yii application.');
    }

    private function viewDirectory(): string
    {
        $app = $this->application();
        $file = $app->getView()->getViewFile();

        return is_string($file) ? dirname($file) : $app->getViewPath();
    }

    /**
     * The directory can be specified in Yii's standard convention
     * using @, // and / prefixes or no prefix for view relative directories.
     *
     * @param string $dir directory name to be resolved
     * @return string the resolved directory name
     */
    protected function resolveTemplateDir(string $dir): string
    {
        if (str_starts_with($dir, '@')) {
            // e.g. "@app/views/dir"
            $dir = Yii::getAlias($dir);
        } elseif (str_starts_with($dir, '//')) {
            // e.g. "//layouts/dir"
            $dir = $this->application()->getViewPath() . DIRECTORY_SEPARATOR . ltrim($dir, '/');
        } elseif (str_starts_with($dir, '/')) {
            // e.g. "/site/dir"
            if ($this->application()->controller !== null) {
                $dir = $this->application()->controller->module->getViewPath() . DIRECTORY_SEPARATOR . ltrim($dir, '/');
            }
        } else {
            // relative to view file
            $dir = $this->viewDirectory() . DIRECTORY_SEPARATOR . $dir;
        }

        return $dir;
    }

    /** @param 'block'|'function' $type */
    public static function registerWidget(Smarty $smarty, string $type, string $alias, string $class): void
    {
        if (!is_subclass_of($class, Widget::class)) {
            throw new InvalidConfigException("$class must extend yii\\base\\Widget.");
        }
        if ($smarty->getRegisteredPlugin($type, $alias) !== null) {
            if (($smarty->registered_classes[$alias] ?? null) !== $class) {
                throw new InvalidConfigException("Smarty $type '$alias' is already registered.");
            }
            return;
        }

        $smarty->registerClass($alias, $class);
        $callback = $type === 'block'
            ? static fn (array $params, ?string $content, Template $template) => self::widgetBlock($class, $params, $content, $template)
            : static function (array $params, Template $template) use ($class): ?string {
                self::widgetBlock($class, $params, null, $template);
                return self::widgetBlock($class, $params, '', $template);
            };
        $smarty->registerPlugin($type, $alias, $callback);
    }

    /**
     * @param class-string<Widget> $class
     * @param array<string, mixed> $params
     */
    private static function widgetBlock(string $class, array $params, ?string $content, Template $template): ?string
    {
        // Check if this is the opening ($content is null) or closing tag.
        if ($content === null) {
            // Figure out where to put the result of the widget call, if any
            $assign = ArrayHelper::remove($params, 'assign', false);
            ob_start();
            ob_implicit_flush(false);
            $widget = $class::begin($params);
            if ($assign) {
                $template->assign($assign, $widget);
            }
            return null;
        }

        echo $content;
        $class::end();

        return (string) ob_get_clean();
    }

    /**
     * Renders a view file.
     *
     * This method is invoked by [[View]] whenever it tries to render a view.
     * Child classes must implement this method to render the given view file.
     *
     * @param View $view the view object used for rendering the file.
     * @param string $file the view file.
     * @param array<string, mixed> $params the parameters to be passed to the view file.
     * @return string the rendering result
     */
    #[\Override]
    public function render($view, $file, $params): string
    {
        $template = $this->smarty->createTemplate($file);
        $template->assign($params);

        // Make Yii params available as smarty config variables
        $template->assignConfigVars(['vars' => $this->application()->params]);

        $template->assign('app', \Yii::$app);
        $template->assign('this', $view);

        $stack = Widget::$stack;
        try {
            return $template->fetch();
        } finally {
            // A failed template may skip closing tags. Preserve widgets from the parent view.
            Widget::$stack = $stack;
        }
    }

    public function aliasHandler(string $type, string $name): string|false
    {
        $file = Yii::getAlias($name);
        return is_file($file) ? $file : false;
    }
}
