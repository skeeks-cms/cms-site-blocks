<?php
namespace skeeks\siteblocks\services;

use skeeks\cms\controllers\ContentElementController;
use skeeks\cms\models\CmsContent;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewPlace;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\source\ContentTypes;
use skeeks\siteblocks\source\Sections;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\theme\SharedAssets;
use yii\db\Query;

/**
 * Шаблоны одного сайта: создание, новая редакция, публикация и возврат, места. Прав не проверяет — это дело того, кто вызывает
 * (API, консоль). Чужой шаблон или редакция — отказ: служба работает только с сайтом, для которого создана.
 */
final class ViewStore
{
    /** Место страницы записи: дальше — номер вида содержимого, поэтому на сайте оно у вида одно, а условие остаётся разделу. */
    private const PAGE = 'page.content.';

    /** @var array<string, array|null> шаблоны, прочитанные в этом запросе */
    private array $published = [];
    /** @var array<string, array{id: int, version: int}>|null */
    private ?array $fragments = null;

    /** @param array<int, int> $drafts номер шаблона => номер редакции вместо опубликованной, 0 — не опубликован */
    public function __construct(private readonly SiteBlocks $blocks, private readonly int $siteId, private readonly array $drafts = []) {}

    public function siteId(): int
    {
        return $this->siteId;
    }

    public function find(string $code): ?CmsSiteView
    {
        return CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId, 'code' => $code])->one();
    }

    /** @return list<CmsSiteView> */
    public function all(): array
    {
        return CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId])->orderBy(['code' => SORT_ASC])->all();
    }

    /** @param string $source у фрагмента пусто: данные ему передаёт шаблон */
    public function create(string $code, string $name, string $source, string $purpose = 'card'): CmsSiteView
    {
        if (($purpose === 'shared') !== in_array($code, SharedAssets::CODES, true)) {
            throw new BlockError('view.code', 'Коды '.implode(' и ', SharedAssets::CODES).' заняты общими CSS и JS сайта');
        }
        if (!in_array($purpose, ['fragment', 'shared'], true)) {
            $this->blocks->source($source);
        } elseif ($source !== '') {
            throw new BlockError('view.source', 'У фрагмента нет источника данных');
        }
        if ($purpose === 'page') {
            self::assertPages();
            $source === 'content' || throw new BlockError('view.source', 'Своя страница бывает у записей: источник шаблона страницы — content');
        }
        $view = new CmsSiteView(['cms_site_id' => $this->siteId, 'code' => $code, 'name' => $name, 'source' => $source, 'purpose' => $purpose]);
        $this->save($view);

        return $view;
    }

    /**
     * Новая редакция. На сайте ничего не меняется, пока её не опубликуют.
     *
     * @param array<string, string|null> $parts wrapper, item, empty, css, js; часть, которой нет, берётся из текущей редакции. Текст фрагмента — item
     * @param array<string, string>|null $params параметры фрагмента, имя => вид (SiteFragments::types()); null — как в текущей редакции
     */
    public function addVersion(CmsSiteView $view, array $parts, string $note = '', ?array $params = null): CmsSiteViewVersion
    {
        $this->own($view);
        $this->assertParts($view, $parts, $params);

        return CmsSiteView::getDb()->transaction(function () use ($view, $parts, $note, $params) {
            $current = $this->locked($view)->currentVersion;

            return $this->insert($view, ...$this->merged($view, $current, $parts, $params), note: $note);
        });
    }

    /**
     * Черновик через API: новая редакция поверх той, которую читали. Чужая правка — отказ, повтор того же вызова новой редакции не создаёт.
     *
     * @param array<string, string|null> $parts части, которых нет, берутся из редакции $base
     * @param array<string, string>|null $params
     * @param int|null $base номер прочитанной редакции; null — шаблона ещё не было
     * @param int|null $latest последняя редакция, если она не $base: знаю о ней и иду мимо
     * @param callable(string, string): void|null $guard скрипт редакции $base и новый: отказывает тому, кому писать его нельзя
     * @return array{0: CmsSiteViewVersion, 1: bool} редакция и «такая уже есть»
     */
    public function draft(CmsSiteView $view, array $parts, string $note, ?array $params, ?int $base, ?int $latest = null, ?callable $guard = null): array
    {
        $this->own($view);
        $this->assertParts($view, $parts, $params);

        return CmsSiteView::getDb()->transaction(function () use ($view, $parts, $note, $params, $base, $latest, $guard) {
            $this->locked($view);
            $newest = CmsSiteViewVersion::find()->andWhere(['cms_site_view_id' => $view->id])->orderBy(['version' => SORT_DESC])->limit(1)->one();
            $from = $base === null ? null : $this->version($view, $base);
            $content = $this->merged($view, $from, $parts, $params);
            $guard and $guard((string) $from?->js, $content[0]['js']);
            if ($newest && [$newest->parts(), $view->purpose === 'fragment' ? $newest->fragmentParams() : []] === $content) {
                return [$newest, true];
            }
            if ($newest && $base === null) {
                throw new BlockError('view.exists', "Шаблон «{$view->code}» уже есть, последняя редакция — {$newest->version}. Прочитайте его через cms_view_get и передайте version");
            }
            if ($newest && $newest->version != $base && $newest->version != $latest) {
                throw new BlockError('view.stale', "После редакции $base шаблона «{$view->code}» появилась редакция {$newest->version}".self::author($newest->created_at, $newest->created_by)
                    .". Ничего не сохранено. Прочитайте её и правьте от неё (version={$newest->version}), а если её правки не нужны, повторите с latest_version={$newest->version}");
            }

            return [$this->insert($view, ...$content, note: $note), false];
        });
    }

    public function version(CmsSiteView $view, int $number): CmsSiteViewVersion
    {
        $this->own($view);

        return CmsSiteViewVersion::find()->andWhere(['cms_site_view_id' => $view->id, 'version' => $number])->one()
            ?? throw new BlockError('view.version', "У шаблона «{$view->code}» нет редакции $number");
    }

    private function assertParts(CmsSiteView $view, array $parts, ?array $params): void
    {
        if ($unknown = array_diff_key($parts, CmsSiteViewVersion::PARTS)) {
            throw new BlockError('view.part', 'Нет такой части шаблона: '.implode(', ', array_keys($unknown)).'. Есть: '.implode(', ', array_keys(CmsSiteViewVersion::PARTS)));
        }
        if ($view->purpose === 'shared' && (array_filter(array_diff_key($parts, [array_search($view->code, SharedAssets::CODES, true) => 1])) || $params)) {
            throw new BlockError('view.part', 'У общих CSS и JS один текст');
        }
        if ($view->purpose === 'page' && array_filter([$parts['wrapper'] ?? null, $parts['empty'] ?? null])) {
            throw new BlockError('view.part', 'У страницы записи один текст — item, обёртки и пустого списка нет');
        }
        $fragment = $view->purpose === 'fragment';
        if ($fragment ? array_filter([$parts['wrapper'] ?? null, $parts['empty'] ?? null]) : $params) {
            throw new BlockError('view.part', $fragment ? 'У фрагмента один текст — item, обёртки и пустого списка нет' : 'Параметры бывают только у фрагмента');
        }
    }

    /** Две записи подряд не получат один номер: редакции одного шаблона добавляются по очереди. */
    private function locked(CmsSiteView $view): CmsSiteView
    {
        return CmsSiteView::findBySql('SELECT * FROM '.CmsSiteView::tableName().' WHERE [[id]] = :id FOR UPDATE', [':id' => $view->id])->one() ?? throw new BlockError('view.unknown', 'Шаблона уже нет');
    }

    /** @return array{0: array<string, string>, 1: array<string, string>} части и параметры новой редакции */
    private function merged(CmsSiteView $view, ?CmsSiteViewVersion $from, array $parts, ?array $params): array
    {
        $texts = [];
        foreach (CmsSiteViewVersion::PARTS as $part => $field) {
            $texts[$part] = str_replace("\r\n", "\n", (string) (array_key_exists($part, $parts) ? $parts[$part] : $from?->$field));
            if (strlen($texts[$part]) > $this->blocks->limits->templateBytes) {
                throw new BlockError('limit.template', "Часть $part больше {$this->blocks->limits->templateBytes} байт");
            }
            if (!mb_check_encoding($texts[$part], 'UTF-8')) {
                throw new BlockError('source.encoding', "Часть $part не в UTF-8");
            }
        }

        return [$texts, $view->purpose === 'fragment' ? $params ?? $from?->fragmentParams() ?? [] : []];
    }

    private function insert(CmsSiteView $view, array $texts, array $params, string $note): CmsSiteViewVersion
    {
        $version = new CmsSiteViewVersion(['cms_site_view_id' => $view->id, 'note' => $note,
            'version' => 1 + (int) CmsSiteViewVersion::find()->andWhere(['cms_site_view_id' => $view->id])->max('version')]);
        foreach (CmsSiteViewVersion::PARTS as $part => $field) {
            $version->$field = $texts[$part] === '' ? null : $texts[$part];
        }
        if ($view->purpose === 'fragment') {
            $version->params = json_encode((object) $params, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        $this->save($version);

        return $version;
    }

    /**
     * Проверка редакции: синтаксис, поля, места вывода.
     *
     * @param array<string, string> $params параметры блока, например ['content' => 'dealers']: поля сверяются с этим видом содержимого
     * @return list<\skeeks\siteblocks\template\Issue>
     */
    public function check(CmsSiteView $view, CmsSiteViewVersion $version, array $params = []): array
    {
        $this->own($view, $version);

        if ($view->purpose === 'shared') {
            return $this->blocks->checkFiles($version->parts());
        }
        if ($view->purpose === 'fragment') {
            return $this->blocks->checkFragment($view->code, $version->parts(), $version->fragmentParams());
        }
        if ($view->purpose === 'page') {
            // Шаблон обязан подходить каждому виду содержимого, за которым он закреплён, а не только тому, что назван.
            $contents = array_values(array_unique([...(isset($params['content']) ? [$this->contentId((string) $params['content'])] : []), ...$this->contentsOf($view)]));

            return $this->blocks->checkPage($version->parts(), $contents ?: [null]);
        }

        return $this->blocks->checkParts($view->source, $version->parts(), $params);
    }

    /**
     * Советы к шаблону страницы: публикации они не мешают.
     *
     * @return list<\skeeks\siteblocks\template\Issue>
     */
    public function advice(CmsSiteView $view, CmsSiteViewVersion $version): array
    {
        $this->own($view, $version);

        return $view->purpose === 'page' ? $this->blocks->pageAdvice($version->parts()) : [];
    }

    /**
     * Редакция становится текущей. Так же делается возврат: прежние редакции никуда не деваются.
     *
     * @param int|null $current редакция, которую видел на сайте тот, кто публикует, 0 — не было никакой; null — не сверять (консоль)
     * @param callable(string, string): void|null $guard скрипт, который на сайте, и скрипт, который станет: отказывает тому, кому менять его нельзя
     * @return bool false — эта редакция уже на сайте
     */
    public function publish(CmsSiteView $view, CmsSiteViewVersion $version, array $params = [], ?int $current = null, ?callable $guard = null): bool
    {
        $this->own($view, $version);

        return $this->inTurn(function () use ($view, $version, $params, $current, $guard) {
            $row = CmsSiteView::findBySql('SELECT * FROM '.CmsSiteView::tableName().' WHERE [[id]] = :id FOR UPDATE', [':id' => $view->id])->one()
                ?? throw new BlockError('view.unknown', 'Шаблона уже нет');
            $was = $row->currentVersion;
            if ($was && (int) $was->id === (int) $version->id) {
                $view->current_version_id = $version->id;

                return false;
            }
            if ($current !== null && $current !== (int) $was?->version) {
                throw new BlockError('view.stale', "На сайте уже другая редакция шаблона «{$view->code}»: ".($was ? "{$was->version}".self::author($row->updated_at, $row->updated_by) : 'его сняли с публикации').', а вы видели '.($current ?: 'неопубликованный').'. Ничего не изменено: посмотрите её через cms_view_get и повторите с её номером');
            }
            // Под тем же замком, что и состояние: иначе между проверкой и публикацией скрипт на сайте мог бы стать другим.
            $guard and $guard((string) $was?->js, (string) $version->js);
            $issues = $this->check($view, $version, $params);
            if ($issues) {
                throw new BlockError('view.invalid', "Редакция {$version->version} шаблона «{$view->code}» не опубликована: ".implode('; ', $issues));
            }
            if ($broken = $this->broken([(int) $view->id => (int) $version->id])) {
                throw new BlockError('view.used', "Редакция {$version->version} фрагмента «{$view->code}» не опубликована, с ней сломались бы шаблоны: ".implode('; ', $broken));
            }
            $view->current_version_id = $version->id;
            $this->save($view);
            $this->forget();

            return true;
        });
    }

    /** Под замком шаблонов сайта, тем же, что у набора изменений. Занят — отказ, на сайте всё по-прежнему. */
    private function inTurn(callable $change): mixed
    {
        try {
            return CmsSiteView::getDb()->transaction(function () use ($change) {
                $this->lock();

                return $change();
            });
        } catch (\yii\db\Exception $error) {
            throw in_array((int) ($error->errorInfo[1] ?? 0), [1205, 1213], true) ? new BlockError('busy', 'Шаблоны сайта сейчас публикуют. Ничего не изменено, повторите через несколько секунд', $error) : $error;
        }
    }

    /** Публикации шаблонов одного сайта идут по очереди: проверка одного шаблона читает опубликованные фрагменты. Только внутри транзакции. */
    public function lock(): void
    {
        CmsSiteView::getDb()->createCommand('SELECT [[id]] FROM '.CmsSiteView::tableName().' WHERE [[cms_site_id]] = :site ORDER BY [[id]] FOR UPDATE', [':site' => $this->siteId])->queryColumn();
        // Прочитанное до замка могло устареть.
        $this->forget();
    }

    /** Указатель на редакцию без проверок: их для всего набора сразу делает ChangeSets. @param int $versionId 0 — снять с публикации */
    public function point(CmsSiteView $view, int $versionId): void
    {
        $this->own($view);
        $view->current_version_id = $versionId ?: null;
        $this->save($view);
        $this->forget();
    }

    public static function author(int|string|null $time, int|string|null $userId): string
    {
        $user = $userId ? \skeeks\cms\models\CmsUser::findOne((int) $userId) : null;

        return $time ? ' ('.implode(', ', array_filter([date('d.m.Y H:i', (int) $time), $user ? (string) $user->shortDisplayName : null])).')' : '';
    }

    public function setActive(CmsSiteView $view, bool $active): void
    {
        $this->own($view);
        $this->inTurn(function () use ($view, $active) {
            if (!$active && $view->purpose === 'fragment' && ($used = $this->usage($view->code))) {
                throw new BlockError('view.used', "Фрагмент «{$view->code}» стоит в шаблонах: ".implode(', ', array_keys($used)));
            }
            $view->is_active = (int) $active;
            $this->save($view);
            $this->forget();
        });
    }

    /**
     * Шаблон блоков источника, у которых view не указан.
     *
     * @param string $scope пусто, tree или content
     */
    public function setPlace(string $source, CmsSiteView $view, string $scope = '', int $scopeId = 0): CmsSiteViewPlace
    {
        $this->own($view);
        if ($view->source !== $source || $view->purpose !== 'card') {
            throw new BlockError('view.source', "Шаблон «{$view->code}» сделан для источника {$view->source}, а не $source");
        }
        if (($scope === '') !== ($scopeId === 0)) {
            throw new BlockError('place.scope', 'Условие места — вид и номер вместе');
        }

        return $this->inTurn(fn () => $this->put("block.$source", $scope, $scopeId, (int) $view->id, true));
    }

    /** Любое изменение места проходит здесь, под замком шаблонов сайта: история мест встанет в одну эту точку. */
    private function put(string $place, string $scope, int $scopeId, int $viewId, bool $active): CmsSiteViewPlace
    {
        $key = ['cms_site_id' => $this->siteId, 'place' => $place, 'scope_type' => $scope, 'scope_id' => $scopeId];
        $row = CmsSiteViewPlace::find()->andWhere($key)->one() ?? new CmsSiteViewPlace($key);
        $row->cms_site_view_id = $viewId;
        $row->is_active = (int) $active;
        $this->save($row);

        return $row;
    }

    private static function assertPages(): void
    {
        SiteBlocks::arePagesEnabled() || throw new BlockError('pages_off', 'Свои страницы записей на этом сайте не включены. Ничего не изменено');
    }

    /**
     * Шаблон страниц записей: у всего вида содержимого или у записей раздела вместе с подразделами. Прежний шаблон этого места заменяется.
     *
     * @param string|int $content код или номер вида содержимого
     * @param string|int|null $section код, путь или номер раздела этого сайта; null — весь вид
     */
    public function setPagePlace(CmsSiteView $view, string|int $content, string|int|null $section = null): CmsSiteViewPlace
    {
        self::assertPages();
        $this->own($view);
        if ($view->purpose !== 'page') {
            throw new BlockError('view.purpose', "Шаблон «{$view->code}» — не страница записи");
        }

        return $this->inTurn(function () use ($view, $content, $section) {
            $contentId = $this->contentId((string) $content);
            $type = CmsContent::findOne($contentId);
            if ($type->base_role === CmsContent::ROLE_PRODUCTS) {
                throw new BlockError('place.products', "«{$type->name}» — товары: своя страница товара шаблоном пока не задаётся");
            }
            $treeId = $section === null ? 0 : (int) Sections::find((string) $section, $this->siteId)->id;
            // Под замком и заново: пока ждали очереди, шаблон могли снять или заменить.
            $row = CmsSiteView::findOne((int) $view->id) ?? throw new BlockError('view.unknown', 'Шаблона уже нет');
            $versionId = (int) ($this->drafts[(int) $row->id] ?? $row->current_version_id);
            if (!$row->is_active || !$versionId) {
                throw new BlockError($row->is_active ? 'view.draft' : 'view.off', "Шаблон «{$row->code}» ".($row->is_active ? 'ещё не опубликован' : 'выключен').'. Место не назначено');
            }
            $version = CmsSiteViewVersion::findOne(['id' => $versionId, 'cms_site_view_id' => $row->id]) ?? throw new BlockError('view.version', 'Редакции шаблона нет');
            if ($issues = $this->check($row, $version, ['content' => (string) $contentId])) {
                throw new BlockError('view.invalid', "Шаблон «{$row->code}» не подходит записям «{$type->name}»: ".implode('; ', $issues));
            }

            return $this->put(self::PAGE.$contentId, $treeId ? 'tree' : '', $treeId, (int) $row->id, true);
        });
    }

    /** Выключенного места будто нет: действует место раздела выше, затем вида содержимого, затем штатная страница. Включить — назначить заново. */
    public function offPagePlace(string|int $content, string|int|null $section = null): bool
    {
        return $this->inTurn(function () use ($content, $section) {
            // Раздел могли уже выключить, а вид содержимого — снять с работы: место всё равно должно выключаться, поэтому годится и просто номер.
            $contentId = ctype_digit((string) $content) ? (int) $content : $this->contentId((string) $content);
            $treeId = $section === null ? 0 : (ctype_digit((string) $section) ? (int) $section : (int) Sections::find((string) $section, $this->siteId)->id);
            $row = CmsSiteViewPlace::find()->andWhere(['cms_site_id' => $this->siteId, 'place' => self::PAGE.$contentId, 'scope_type' => $treeId ? 'tree' : '', 'scope_id' => $treeId])->one();
            if (!$row || !$row->is_active) {
                return false;
            }
            $this->put($row->place, $row->scope_type, (int) $row->scope_id, (int) $row->cms_site_view_id, false);

            return true;
        });
    }

    /** @return list<CmsSiteViewPlace> места страниц этого сайта, и выключенные тоже */
    public function pagePlaces(string|int|null $content = null): array
    {
        $query = CmsSiteViewPlace::find()->andWhere(['cms_site_id' => $this->siteId])->orderBy(['place' => SORT_ASC, 'scope_type' => SORT_ASC, 'scope_id' => SORT_ASC]);

        return $query->andWhere($content === null ? ['like', 'place', self::PAGE.'%', false] : ['place' => self::PAGE.$this->contentId((string) $content)])->all();
    }

    /**
     * Почему назначенная страница может не показаться, хотя место верное.
     *
     * @return list<string>
     */
    public function pageWarnings(string|int $content): array
    {
        $type = CmsContent::findOne($this->contentId((string) $content));
        $result = $type->is_have_page ? [] : ["У вида содержимого «{$type->name}» отключены собственные страницы: ссылок на них на сайте нет"];
        try {
            $module = \Yii::$app->getModule('cms');
            $class = $module?->controllerMap['content-element'] ?? ContentElementController::class;
            $class = is_array($class) ? $class['class'] ?? $class['__class'] ?? '' : $class;
            $owner = (new \ReflectionMethod($class, 'actionView'))->getDeclaringClass()->getName();
            if ($owner !== ContentElementController::class) {
                $result[] = "Страницы записей на этом сайте выводит свой код проекта ($owner): назначенный шаблон может не действовать";
            }
        } catch (\Throwable) {
            $result[] = 'Не удалось узнать, чем сайт выводит страницы записей: назначенный шаблон может не действовать';
        }

        return $result;
    }

    /**
     * Шаблон страницы записи: место ближайшего вверх раздела, затем место вида содержимого. Место решает раньше состояния шаблона: снятый с публикации
     * шаблон раздела общий шаблон не заменяет, у такой записи штатная страница.
     *
     * @param list<int> $treeIds раздел записи и все над ним, ближайший первым
     * @return array{id: int, code: string, source: string, purpose: string, version: int, active: bool}|null
     */
    public function pageFor(int $contentId, array $treeIds): ?array
    {
        $rows = (new Query)->select(['p.scope_type', 'p.scope_id', 'v.id', 'v.code', 'v.source', 'v.purpose', 'v.current_version_id', 'v.is_active'])->from(['p' => CmsSiteViewPlace::tableName()])
            ->innerJoin(['v' => CmsSiteView::tableName()], 'v.id = p.cms_site_view_id AND v.cms_site_id = p.cms_site_id')
            ->andWhere(['p.cms_site_id' => $this->siteId, 'p.place' => self::PAGE.$contentId, 'p.is_active' => 1, 'v.purpose' => 'page'])
            ->andWhere(['or', ['p.scope_type' => '', 'p.scope_id' => 0], ['p.scope_type' => 'tree', 'p.scope_id' => $treeIds]])->all(CmsSiteView::getDb());
        $order = array_flip($treeIds);
        usort($rows, fn ($a, $b) => ($a['scope_type'] === '' ? PHP_INT_MAX : $order[(int) $a['scope_id']]) <=> ($b['scope_type'] === '' ? PHP_INT_MAX : $order[(int) $b['scope_id']]));
        $row = $rows[0] ?? null;

        return $row ? ['id' => (int) $row['id'], 'code' => $row['code'], 'source' => $row['source'], 'purpose' => $row['purpose'],
            'version' => (int) ($this->drafts[(int) $row['id']] ?? $row['current_version_id']), 'active' => (bool) $row['is_active']] : null;
    }

    private function contentId(string $content): int
    {
        // Без общего кеша: место назначают один раз, а вид содержимого могли только что создать или выключить.
        return ContentTypes::get($content, new SourceContext(\skeeks\cms\models\CmsSite::findOne($this->siteId), new BlockCache(new \yii\caching\ArrayCache, 60)))['id'];
    }

    /** @return list<int> виды содержимого, страницы которых выводит этот шаблон */
    private function contentsOf(CmsSiteView $view): array
    {
        $places = CmsSiteViewPlace::find()->select('place')->distinct()->andWhere(['cms_site_id' => $this->siteId, 'cms_site_view_id' => $view->id, 'is_active' => 1])->andWhere(['like', 'place', self::PAGE.'%', false])->column();
        $ids = array_map(fn ($place) => (int) substr($place, strlen(self::PAGE)), $places);

        // Вид содержимого удалили, а место осталось: проверять уже нечего.
        return array_map('intval', $ids ? CmsContent::find()->select('id')->andWhere(['id' => $ids])->orderBy(['id' => SORT_ASC])->column() : []);
    }

    /** Код шаблона для блока без view. @param list<array{0: string, 1: int}> $scopes от узкого к общему */
    public function placed(string $source, array $scopes): ?string
    {
        $scopes[] = ['', 0];
        $rows = (new Query)->select(['p.scope_type', 'p.scope_id', 'v.code'])->from(['p' => CmsSiteViewPlace::tableName()])
            ->innerJoin(['v' => CmsSiteView::tableName()], 'v.id = p.cms_site_view_id AND v.cms_site_id = p.cms_site_id')
            ->andWhere(['p.cms_site_id' => $this->siteId, 'p.place' => "block.$source", 'p.is_active' => 1, 'v.is_active' => 1])
            ->andWhere(['or', ...array_map(fn ($scope) => ['p.scope_type' => $scope[0], 'p.scope_id' => $scope[1]], $scopes)])->all(CmsSiteView::getDb());
        foreach ($scopes as [$type, $id]) {
            foreach ($rows as $row) {
                if ($row['scope_type'] === $type && (int) $row['scope_id'] === $id) {
                    return $row['code'];
                }
            }
        }

        return null;
    }

    /** Одним запросом читает шаблоны всех блоков текста, вместе с ними — указатели на фрагменты сайта. */
    public function preload(array $codes): void
    {
        $codes = array_values(array_diff(array_unique(array_filter($codes, fn ($code) => Pcre::match('~^[a-z0-9][a-z0-9_-]{0,63}$~D', $code))), array_keys($this->published)));
        if (!$codes) {
            return;
        }
        $this->published += array_fill_keys($codes, null);
        $where = ['code' => $codes];
        if ($this->fragments === null) {
            $this->fragments = [];
            $where = ['or', $where, ['purpose' => 'fragment']];
        }
        $rows = (new Query)->select(['id', 'code', 'source', 'purpose', 'current_version_id', 'is_active'])->from(CmsSiteView::tableName())
            ->andWhere(['cms_site_id' => $this->siteId])->andWhere($where)->all(CmsSiteView::getDb());
        foreach ($rows as $row) {
            $row['current_version_id'] = $this->drafts[(int) $row['id']] ?? $row['current_version_id'];
            if ($row['purpose'] === 'fragment' && $row['is_active'] && $row['current_version_id']) {
                $this->fragments[$row['code']] = ['id' => (int) $row['id'], 'version' => (int) $row['current_version_id']];
            }
            if (!in_array($row['code'], $codes, true)) {
                continue;
            }
            $this->published[$row['code']] = ['id' => (int) $row['id'], 'code' => $row['code'], 'source' => $row['source'], 'purpose' => $row['purpose'],
                'version' => (int) $row['current_version_id'], 'active' => (bool) $row['is_active']];
        }
    }

    /** @return array<string, array{id: int, version: int}> опубликованные фрагменты: код => редакция */
    public function fragments(): array
    {
        if ($this->fragments === null) {
            $this->fragments = [];
            foreach (CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId, 'purpose' => 'fragment', 'is_active' => 1])->all() as $view) {
                $version = (int) ($this->drafts[(int) $view->id] ?? $view->current_version_id);
                $version and $this->fragments[$view->code] = ['id' => (int) $view->id, 'version' => $version];
            }
        }
        ksort($this->fragments);

        return $this->fragments;
    }

    /** @return array{id: int, code: string, source: string, purpose: string, version: int, active: bool} что видит посетитель; текст редакции — отдельно */
    public function published(string $code, string $source): array
    {
        $this->preload([$code]);
        $view = $this->published[$code] ?? null;
        if (!$view) {
            throw new BlockError('view.unknown', 'На сайте нет шаблона «'.mb_substr($code, 0, 64).'»');
        }
        if (!$view['active']) {
            throw new BlockError('view.off', "Шаблон «{$code}» выключен");
        }
        if (!$view['version']) {
            throw new BlockError('view.draft', "Шаблон «{$code}» ещё не опубликован");
        }
        if ($view['source'] !== $source || $view['purpose'] !== 'card') {
            throw new BlockError('view.source', "Шаблон «{$code}» сделан для источника {$view['source']} ({$view['purpose']}), блок — $source");
        }

        return $view;
    }

    /** @return array<string, string> */
    public function parts(int $viewId, int $versionId): array
    {
        $version = CmsSiteViewVersion::find()->andWhere(['id' => $versionId, 'cms_site_view_id' => $viewId])->one();

        return $version ? $version->parts() : throw new BlockError('view.version', 'Редакции шаблона нет');
    }

    /**
     * Шаблоны и фрагменты на сайте с их редакциями; с черновиками — какими они станут.
     *
     * @return array<string, array{0: CmsSiteView, 1: CmsSiteViewVersion}>
     */
    private function shown(): array
    {
        $views = CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId, 'is_active' => 1])->indexBy('id')->all();
        $ids = [];
        foreach ($views as $view) {
            $ids[$view->id] = (int) ($this->drafts[(int) $view->id] ?? $view->current_version_id);
        }
        $versions = CmsSiteViewVersion::find()->andWhere(['id' => array_values(array_filter($ids))])->indexBy('id')->all();
        $result = [];
        foreach ($views as $view) {
            isset($versions[$ids[$view->id]]) and $result[$view->code] = [$view, $versions[$ids[$view->id]]];
        }

        return $result;
    }

    /**
     * Опубликованные шаблоны и фрагменты, до которых доходят эти фрагменты, в том числе через другие фрагменты.
     *
     * @return array<string, CmsSiteView>
     */
    public function usage(string ...$codes): array
    {
        $shown = $this->shown();
        $names = array_map(fn ($pair) => $this->fragmentsOf($pair[0], $pair[1]), $shown);
        $found = [];
        $queue = $codes;
        while ($queue) { // дальше тянется только через фрагменты: шаблон блока в другой шаблон не вставляют
            $name = array_shift($queue);
            foreach ($names as $user => $used) {
                if (in_array($name, $used, true) && !isset($found[$user]) && !in_array((string) $user, $codes, true)) {
                    $found[$user] = true;
                    $shown[$user][0]->purpose === 'fragment' and $queue[] = (string) $user;
                }
            }
        }

        return array_map(fn ($pair) => $pair[0], array_intersect_key($shown, $found));
    }

    /** @return list<string> */
    private function fragmentsOf(CmsSiteView $view, CmsSiteViewVersion $version): array
    {
        return $this->blocks->fragmentsOf($view->purpose === 'card' ? $view->source : null, $version->parts(), $version->fragmentParams(), $view->purpose === 'page');
    }

    /**
     * Скрипты шаблона и всех фрагментов, до которых он доходит, как они есть на сайте (с черновиками — какими станут).
     *
     * @param list<string> $codes
     * @return array<string, string>
     */
    public function scripts(array $codes): array
    {
        $shown = $this->shown();
        $result = [];
        while ($codes) {
            $code = array_shift($codes);
            if (isset($result[$code]) || !isset($shown[$code])) {
                continue;
            }
            [$view, $version] = $shown[$code];
            $result[$code] = (string) $version->js;
            array_push($codes, ...$this->fragmentsOf($view, $version));
        }

        return $result;
    }

    /**
     * Что сломается на сайте, если редакции станут такими. Ошибки, которые были у шаблона и без этого, не мешают. Сами шаблоны
     * списка здесь не проверяются.
     *
     * @param array<int, int> $drafts номер шаблона => номер редакции, 0 — не опубликован
     * @return list<string>
     */
    public function broken(array $drafts): array
    {
        $codes = CmsSiteView::find()->select('code')->andWhere(['cms_site_id' => $this->siteId, 'id' => array_keys($drafts), 'purpose' => 'fragment'])->column();
        if (!$codes) {
            return [];
        }
        $after = $this->blocks->withDrafts($drafts);
        $result = [];
        foreach ($this->usage(...$codes) as $view) {
            if (isset($drafts[(int) $view->id])) {
                continue;
            }
            $check = fn (SiteBlocks $blocks) => array_map('strval', $blocks->views($this->siteId)->check($view, $view->currentVersion));
            foreach (array_diff($check($after), $check($this->blocks)) as $issue) {
                $result[] = "«{$view->code}» — $issue";
            }
        }

        return $result;
    }

    public function forget(): void
    {
        $this->published = [];
        $this->fragments = null;
        $this->blocks->forgetTemplates();
    }

    private function own(CmsSiteView $view, ?CmsSiteViewVersion $version = null): void
    {
        if ((int) $view->cms_site_id !== $this->siteId || $view->isNewRecord) {
            throw new BlockError('view.unknown', 'Шаблон принадлежит другому сайту');
        }
        if ($version && (int) $version->cms_site_view_id !== (int) $view->id) {
            throw new BlockError('view.version', 'Редакция принадлежит другому шаблону');
        }
    }

    private function save(\yii\db\ActiveRecord $record): void
    {
        if (!$record->save()) {
            throw new BlockError('view.save', implode(' ', $record->getFirstErrors()));
        }
    }
}
