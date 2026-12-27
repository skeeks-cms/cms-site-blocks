<?php
namespace skeeks\siteblocks\theme;

use skeeks\cms\backend\BackendComponent;
use skeeks\siteblocks\SiteBlocks;
use yii\web\Application;
use yii\web\View;

/** Конец каждой страницы сайта: общие CSS и JS, палитра. Странице, которой они не нужны, это ничего не печатает. */
final class PageEnd
{
    public static function watch(Application $app): void
    {
        $app->on(Application::EVENT_BEFORE_ACTION, static function () use ($app) {
            static $watched = null;
            $view = $app->get('view', false);
            if ($view instanceof View && $watched !== $view) {
                $watched = $view;
                $view->on(View::EVENT_END_BODY, static fn () => self::finish($app, $view));
            }
        });
    }

    private static function finish(Application $app, View $view): void
    {
        try {
            $blocks = $app->has('siteBlocks', true) ? $app->get('siteBlocks') : null;
            // Кабинет посетителя показывает шапку сайта: если она своя, ей нужны и общие стили. Админка её не выводит.
            if ($app->request->isAjax || !$app->skeeks->site || (class_exists(BackendComponent::class) && BackendComponent::getCurrent() && !$blocks?->hasArea())) {
                return;
            }
            $shared = $blocks ? $blocks->shared() : SharedAssets::of((int) $app->skeeks->site->id, $app->cache);
            // Страница уже собрана и лежит в буфере макета.
            $html = (string) ob_get_contents();
            if ($shared || $blocks?->isUsed() || str_contains($html, Palette::MARK) || str_contains((string) ($view->theme->css_code ?? ''), Palette::MARK)) {
                $app->get('siteBlocks')->finishPage($view, $shared, $html);
            }
        } catch (\Throwable $error) {
            \Yii::error('Общие стили и скрипты не подключены: '.$error, SiteBlocks::LOG);
        }
    }
}
