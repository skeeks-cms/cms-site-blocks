<?php
namespace skeeks\siteblocks\preview;

use skeeks\cms\models\CmsTheme;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\models\CmsSiteChangeSet;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\SiteBlocks;
use yii\base\Theme;
use yii\caching\ArrayCache;
use yii\web\Application;
use yii\web\Response;

/**
 * Страница сайта с черновиками набора по подписанной ссылке.
 *
 * Черновики пишутся в саму базу внутри транзакции, которую нельзя завершить (DraftDatabase): страница, списки, описания и блоки
 * собираются тем же кодом, что после публикации, а запись, которую по пути сохранит чужой обработчик, пропадает вместе с ними.
 * Запрос отрезан от посетителя: свой кеш и сессия в памяти, входа и кук нет.
 */
final class PagePreview
{
    /** Обычному запросу это стоит одной проверки параметра. */
    public static function watch(Application $app): void
    {
        if (isset($_GET[PreviewLink::PARAM])) {
            // Раньше всех: ни один обработчик ещё не прочитал ни страницу, ни сессию.
            $app->on(Application::EVENT_BEFORE_REQUEST, fn () => self::begin($app), null, false);
        }
    }

    private static function begin(Application $app): void
    {
        $token = $_GET[PreviewLink::PARAM];
        $request = $app->request;
        $link = null;
        if (is_string($token) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && $request->getMethod() === 'GET') {
            try {
                $site = $app->skeeks->site;
                $link = $site ? PreviewLink::verify($token, (string) $request->getUrl(), (int) $site->id) : null;
            } catch (\Throwable $error) {
                \Yii::error('Ссылка просмотра не проверена: '.$error, SiteBlocks::LOG);
            }
        }
        if (!$link) {
            return; // обычная страница сайта
        }
        try {
            self::separate($app);
            self::drafts($app, $link);
        } catch (\Throwable $error) {
            \Yii::error('Предпросмотр не открыт: '.$error, SiteBlocks::LOG);
            DraftDatabase::end();
            $app->response->format = Response::FORMAT_RAW;
            $app->response->statusCode = 503;
            $app->response->headers->set('Retry-After', '5');
            $app->response->headers->set('Content-Type', 'text/plain; charset=UTF-8');
            $app->response->data = 'Предпросмотр сейчас не открывается: эти же страницы меняют или сайт обновляется. Повторите через несколько секунд.';
            $app->end();
        }
    }

    /** Всё, чем запрос связан с посетителем и с другими запросами. */
    private static function separate(Application $app): void
    {
        $request = $app->request;
        // Дальше страница открыта по своему обычному адресу: ссылки, канонический адрес и переходы токена не видят.
        unset($_GET[PreviewLink::PARAM], $_REQUEST[PreviewLink::PARAM]);
        [$path, $query] = explode('?', (string) $request->getUrl(), 2) + [1 => ''];
        $query = implode('&', array_filter(explode('&', $query), fn ($pair) => $pair !== '' && urldecode(explode('=', $pair, 2)[0]) !== PreviewLink::PARAM));
        $request->setUrl($path.($query === '' ? '' : "?$query"));
        $_SERVER['REQUEST_URI'] = $request->getUrl();
        $_SERVER['QUERY_STRING'] = $query;
        $request->setQueryParams($_GET);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_abort();
        }
        $_COOKIE = [];
        $app->set('session', new MemorySession);
        if ($app->has('user')) {
            $app->user->enableSession = false;
            $app->user->enableAutoLogin = false;
            $app->user->setIdentity(null);
        }
        $app->set('cache', new ArrayCache);

        // Счётчики из настроек сайта. Код в HTML-блоке head остаётся без скриптов: в нём же бывают шрифты и стили.
        if ($app->has('seo')) {
            $seo = $app->seo;
            foreach (['countersContent' => fn () => '', 'header_content' => fn ($html) => preg_replace('~<(script|noscript)\b.*?</\1\s*>~is', '', (string) $html), 'canUrl' => fn () => false] as $name => $value) {
                $seo->hasProperty($name) and $seo->$name = $value($seo->hasProperty($name) ? $seo->$name : null);
            }
        }
        $app->response->on(Response::EVENT_AFTER_PREPARE, fn ($event) => self::close($event->sender));
    }

    /** Ответ не хранится нигде и ничего не оставляет у того, кто смотрит. */
    private static function close(Response $response): void
    {
        $response->getCookies()->removeAll();
        header_remove('Set-Cookie');
        foreach (['ETag', 'Last-Modified', 'Expires', 'X-Accel-Expires'] as $name) {
            $response->headers->remove($name);
            header_remove($name);
        }
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Accel-Expires', '0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');
    }

    private static function drafts(Application $app, PreviewLink $link): void
    {
        $db = CmsSiteChangeSet::getDb();
        DraftDatabase::begin($db, ['{{%cms_tree}}', '{{%cms_content_element}}', '{{%cms_theme}}', CmsSiteView::tableName()]);
        // Самым последним: до этого любой обработчик ещё может сохранить запись, которую прочитал с черновиком.
        register_shutdown_function(static function () { register_shutdown_function([DraftDatabase::class, 'end']); });

        $definition = $app->getComponents()['siteBlocks'] ?? SiteBlocks::class;
        $definition = is_array($definition) ? $definition : ['class' => is_string($definition) ? $definition : SiteBlocks::class];
        $app->set('siteBlocks', ['isolated' => true, 'at' => $link->at] + $definition);

        $sets = new ChangeSets($app->get('siteBlocks'), (int) $app->skeeks->site->id, Access::full());
        $themes = [];
        foreach ($sets->find($link->setId)->items as $item) {
            $sets->kind($item)->show($item, $db);
            $item->object_type === 'cms_theme' and $themes[(int) $item->object_id][] = $item->field;
        }
        $themes and self::theme($app, $themes);
    }

    /**
     * Тема прочитана ещё до начала запроса, и ядро передаст ей настройки из той записи. Новые ставятся сразу после этого.
     *
     * @param array<int, list<string>> $fields тема => настройки
     */
    private static function theme(Application $app, array $fields): void
    {
        $theme = $app->view->theme;
        if (!$theme instanceof Theme) {
            return;
        }
        $theme->on(\yii\base\View::EVENT_BEFORE_RENDER, function () use ($app, $theme, $fields) {
            foreach (CmsTheme::find()->andWhere(['id' => array_keys($fields), 'cms_site_id' => (int) $app->skeeks->site->id])->all() as $record) {
                $shown = $app->view->forceThemeId ? $record->code === $app->view->forceThemeId : (bool) $record->is_active;
                $draft = $shown ? $record->objectTheme : null;
                foreach ($draft ? $fields[(int) $record->id] : [] as $field) {
                    $theme->canSetProperty($field) and $theme->$field = $draft->$field;
                }
            }
        }, null, false);
    }
}
