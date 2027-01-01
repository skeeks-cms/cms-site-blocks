<?php
namespace skeeks\siteblocks\preview;

use skeeks\siteblocks\Pcre;
use skeeks\cms\models\CmsTheme;
use skeeks\cms\seo\vendor\CanUrl;
use skeeks\siteblocks\changes\Access;
use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\SiteBlocks;
use yii\base\Event;
use yii\base\Theme;
use yii\caching\ArrayCache;
use yii\db\Connection;
use yii\mail\BaseMailer;
use yii\mail\MailEvent;
use yii\web\Application;
use yii\web\Request;
use yii\web\Response;

/**
 * Страница сайта с черновиками набора по подписанной ссылке.
 *
 * База на время запроса только для чтения (ReadOnlyDatabase), поэтому черновик можно ставить прямо в прочитанную запись (Drafts):
 * сохранить её не сможет никто. Замков просмотр не берёт. Запрос отрезан от посетителя: свой кеш и сессия в памяти, входа и кук нет.
 */
final class PagePreview
{
    /** allow-same-origin, allow-popups и allow-top-navigation не даются: любое из них возвращает скрипту сайт. */
    private const SANDBOX = "sandbox allow-scripts; connect-src 'none'; form-action 'none'; base-uri 'none'; object-src 'none'";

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
        // Порцию блока просят методом POST: записать она ничего не может, база здесь только для чтения.
        $method = self::isMore($request) ? 'POST' : 'GET';
        if (is_string($token) && ($_SERVER['REQUEST_METHOD'] ?? '') === $method && $request->getMethod() === $method) {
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
            $app->response->format = Response::FORMAT_RAW;
            $app->response->statusCode = 503;
            $app->response->headers->set('Content-Type', 'text/plain; charset=UTF-8');
            $app->response->data = $error instanceof \DomainException ? $error->getMessage() : 'Предпросмотр не открывается: база сайта не перешла в режим «только чтение», а без него черновики показывать нельзя.';
            $app->end();
        }
    }

    private static function isMore(Request $request): bool
    {
        $path = static fn (string $url) => trim((string) parse_url($url, PHP_URL_PATH), '/');

        return $path((string) $request->getUrl()) === $path(SiteBlocks::moreAddress());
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
        unset($_SERVER['HTTP_COOKIE']);
        $request->headers->remove('Cookie');
        // Коллекция запроса могла быть прочитана раньше: сама она уже не изменится.
        $cookies = $request->getCookies();
        $cookies->readOnly = false;
        $cookies->removeAll();
        $cookies->readOnly = true;
        $app->set('session', new MemorySession);
        if ($app->has('user')) {
            $app->user->enableSession = false;
            $app->user->enableAutoLogin = false;
            $app->user->setIdentity(null);
        }
        $app->set('cache', new ArrayCache);
        // Договор для других пакетов: то, что ушло бы наружу или в базу, на такой странице выключается и говорит почему.
        $app->params['siteBlocks']['preview'] = SiteBlocks::PREVIEW;
        $app->response->on(Response::EVENT_AFTER_PREPARE, fn ($event) => self::close($event->sender));

        foreach ($app->getComponents() as $id => $definition) { // ещё не созданное соединение тоже получит свой класс команд
            $class = is_array($definition) ? $definition['class'] ?? $definition['__class'] ?? '' : (is_string($definition) ? $definition : '');
            is_string($class) && $class !== '' && is_a($class, Connection::class, true) and $app->get($id);
        }
        ReadOnlyDatabase::enforce($app->getComponents(false));
        // Письма и задания очереди уходят не только через базу.
        Event::on(BaseMailer::class, BaseMailer::EVENT_BEFORE_SEND, static function (MailEvent $event) { $event->isValid = false; });
        Event::on('yii\queue\Queue', 'beforePush', static function (Event $event) { $event->handled = true; });

        // Счётчики из настроек сайта. Код в HTML-блоке head остаётся без скриптов: в нём же бывают шрифты и стили.
        if ($app->has('seo')) {
            $seo = $app->seo;
            foreach (['countersContent' => fn () => '', 'header_content' => fn ($html) => Pcre::replace('~<(script|noscript)\b.*?</\1\s*>~is', '', (string) $html), 'canUrl' => fn ($now) => $now === false || !class_exists(CanUrl::class) ? false : new SilentCanUrl] as $name => $value) {
                $seo->hasProperty($name) and $seo->$name = $value($seo->hasProperty($name) ? $seo->$name : null);
            }
        }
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
        $sets = new ChangeSets($app->get('siteBlocks'), (int) $app->skeeks->site->id, Access::full());
        $drafts = new Drafts;
        $set = $sets->find($link->setId);
        // Сравнивается с тем, что на сайте, поэтому раньше подстановки. На быстром сайте вошедшему скрипты не выдаются, а здесь его не узнать.
        $sandbox = $sets->hasNewScripts($set) || $app->get('siteBlocks')->scriptOutput()?->isGuarded() !== false;
        foreach ($set->items as $item) {
            $sets->kind($item)->show($item, $drafts);
        }
        $drafts->attach();
        // Истории при показе писать нечего, а её именованный замок задержал бы настоящее сохранение.
        $app->siteRevisions->enabled = false;
        // Прочитанное сайтом до начала запроса черновиков ещё не видело.
        foreach (array_keys($app->skeeks->site->getRelatedRecords()) as $relation) {
            unset($app->skeeks->site->$relation);
        }

        $definition = $app->getComponents()['siteBlocks'] ?? SiteBlocks::class;
        $definition = is_array($definition) ? $definition : ['class' => is_string($definition) ? $definition : SiteBlocks::class];
        $app->set('siteBlocks', ['isolated' => true, 'sandbox' => $sandbox, 'at' => $link->at, 'drafts' => $drafts->views, 'placeDrafts' => $drafts->places, 'sectionDrafts' => $drafts->sections, 'orderDrafts' => $drafts->orders,
            'moreUrl' => PreviewLink::sign($set, SiteBlocks::moreAddress(), $link->at)] + $definition);
        // Создан сразу: страница без единого блока иначе взяла бы общие CSS и JS с сайта, а не из набора.
        $app->get('siteBlocks');
        $drafts->themes() and self::theme($app, $drafts->themes());
        $sandbox and self::sandbox($app->response);
    }

    /**
     * Черновой скрипт не должен работать от имени сайта: ссылку может открыть вошедший сотрудник, и браузер приложит его куки. В песочнице у
     * страницы чужой источник: ни кук, ни запросов к сайту, ни отправки форм.
     */
    private static function sandbox(Response $response): void
    {
        $response->on(Response::EVENT_BEFORE_SEND, static function () use ($response) {
            // Политики складываются. Поставленную мимо Yii он при отправке заменил бы своей.
            foreach (headers_list() as $header) {
                if (Pcre::match('~^content-security-policy:\s*(.+)$~i', $header, $m)) {
                    $response->headers->add('Content-Security-Policy', $m[1]);
                }
            }
        });
        // Дважды: обычным заголовком и самым последним, когда PHP уже отправляет заголовки. Обычный может заменить другой обработчик, а
        // последний PHP помнит один на запрос, и его займёт следующий, кто попросит. Две одинаковые политики действуют как одна.
        $policy = 'Content-Security-Policy: '.self::SANDBOX;
        header($policy, false);
        if (!header_register_callback(static function () use ($policy) { header($policy, false); })) {
            throw new \DomainException('Предпросмотр не открывается: сервер не дал закрыть скрипты черновика в песочницу, а без неё показывать их нельзя.');
        }
    }

    /**
     * Тема прочитана ещё до начала запроса, и ядро передаст ей настройки из той записи. Новые ставятся сразу после этого.
     *
     * @param array<int, array<string, string|null>> $fields тема => настройки
     */
    private static function theme(Application $app, array $fields): void
    {
        $theme = $app->view->theme;
        if (!$theme instanceof Theme) {
            return;
        }
        // Иначе тема положила бы стили с черновиком в общую папку файлом, и остались бы они там навсегда.
        if (!method_exists($theme, 'inlineTemplateCss')) {
            throw new \DomainException('Предпросмотр не открывается: тема сайта не умеет показать черновик своих настроек, не сохраняя его файлом. Обновите тему или уберите её настройки из набора.');
        }
        $theme->inlineTemplateCss();
        $theme->on(\yii\base\View::EVENT_BEFORE_RENDER, function () use ($app, $theme, $fields) {
            foreach (CmsTheme::find()->andWhere(['id' => array_keys($fields), 'cms_site_id' => (int) $app->skeeks->site->id])->all() as $record) {
                $shown = $app->view->forceThemeId ? $record->code === $app->view->forceThemeId : (bool) $record->is_active;
                $draft = $shown ? $record->objectTheme : null;
                foreach ($draft ? array_keys($fields[(int) $record->id]) : [] as $field) {
                    $theme->canSetProperty($field) and $theme->$field = $draft->$field;
                }
            }
        }, null, false);
    }
}
