<?php
namespace skeeks\siteblocks\admin;

use skeeks\cms\models\Tree;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\changes\ChangeSets;

/** Кто правит секции в админке: тот, кто вправе править сам раздел. Скрипт — отдельное право. */
final class SectionAccess
{
    /** RBAC. Администраторы получают его вместе с обновлением прав (rbac/init), остальным выдают отдельно. */
    public const SCRIPT = 'cmsSiteBlocks/script';

    /** Решает действие «Редактирование» раздела с этим же разделом: его привилегия, «только свои», проверки проекта. */
    public static function canEdit(Tree $tree): bool
    {
        [$controller] = \Yii::$app->createController('/cms/admin-tree') ?: [null];
        if (!$controller) {
            return false;
        }
        $controller->model = $tree;
        $action = $controller->createAction('update');

        return $action && $controller->isAllow && $action->isAllow;
    }

    public static function canScript(): bool
    {
        return \Yii::$app->user->can(self::SCRIPT);
    }

    public static function access(): Access
    {
        return new Access(static fn (string $right) => $right !== ChangeSets::SCRIPT || self::canScript());
    }
}
