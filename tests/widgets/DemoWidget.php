<?php

/**
 * @link https://www.yiiframework.com/
 * @copyright Copyright (c) 2008 Yii Software LLC
 * @license https://www.yiiframework.com/license/
 */

declare(strict_types=1);

/**
 * @package yii2-smarty
 * @author Simon Karlen <simi.albi@gmail.com>
 */

namespace yiiunit\smarty\widgets;

use yii\base\Widget;

class DemoWidget extends Widget
{
    /**
     * @var bool Prevent
     */
    public bool $hidden = false;

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function init(): void
    {
        parent::init();

        if ($this->hidden) {
            $this->on(self::EVENT_BEFORE_RUN, static function (\yii\base\WidgetEvent $event): void {
                $event->isValid = false;
            });
        }
    }

    /**
     * {@inheritdoc}
     */
    #[\Override]
    public function run(): string
    {
        return 'test';
    }
}
