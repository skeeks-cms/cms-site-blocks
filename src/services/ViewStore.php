<?php
namespace skeeks\siteblocks\services;

use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewPlace;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\SiteTime;
use skeeks\siteblocks\theme\SharedAssets;
use yii\db\Query;

/**
 * Шаблоны одного сайта: создание, новая редакция, публикация и возврат, места. Прав не проверяет — это дело того, кто вызывает
 * (API, консоль). Чужой шаблон или редакция — отказ: служба работает только с сайтом, для которого создана.
 */
final class ViewStore
{
    /** @var array<string, array> шаблоны сайта, прочитанные в этом запросе: load() */
    private array $published = [];
    /** @var array<string, array{id: int, version: int}>|null */
    private ?array $fragments = null;
    /** @var list<array> места шапки и подвала, прочитанные вместе с шаблонами */
    private array $areaRows = [];
    /** @var list<array>|null действующие вставки, прочитанные тем же запросом; null — о них тогда ещё не знали */
    private ?array $insertRows = null;
    private ?PlaceStore $places = null;
    /** @var array<string, string> код шаблона => fingerprint() */
    private array $prints = [];

    /**
     * @param array<int, int> $drafts номер шаблона => номер редакции вместо опубликованной, 0 — не опубликован
     * @param array<int, int> $placeDrafts место => запись его истории вместо действующей, 0 — места нет
     */
    public function __construct(private readonly SiteBlocks $blocks, private readonly int $siteId, private readonly array $drafts = [], private readonly array $placeDrafts = []) {}

    public function places(): PlaceStore
    {
        return $this->places ??= new PlaceStore($this->blocks, $this, $this->siteId, $this->placeDrafts);
    }

    /** Редакция, которую видит посетитель; с черновиками — которую увидит. 0 — не опубликован. */
    public function versionOf(CmsSiteView|array $view): int
    {
        return (int) ($this->drafts[(int) $view['id']] ?? $view['current_version_id']);
    }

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

    /** @param string $source у фрагмента пусто: данные ему передаёт шаблон; у шапки и подвала — тоже: у них только site, page и section */
    public function create(string $code, string $name, string $source, string $purpose = 'card'): CmsSiteView
    {
        if (($purpose === 'shared') !== in_array($code, SharedAssets::CODES, true)) {
            throw new BlockError('view.code', 'Коды '.implode(' и ', SharedAssets::CODES).' заняты общими CSS и JS сайта');
        }
        $area = PlaceStore::AREAS[$purpose] ?? null;
        if ($purpose === 'insert') {
            SiteBlocks::areInsertsEnabled() || throw new BlockError('inserts_off', 'Вставки в штатные страницы на этом сайте не включены. Ничего не изменено');
            $sources = array_values(array_unique(array_filter(array_column($this->blocks->insertPlaces()?->insertPlaces() ?? throw new BlockError('place.insert', 'Мест для вставок на этом сайте нет: их даёт магазин. Обновите skeeks/cms-shop вместе с темой'), 'source'))));
            $source === '' || in_array($source, $sources, true) || throw new BlockError('view.source', "У вставки нет source=$source: ".implode(', ', $sources).' — поля открытой записи в item, без source — только page, section и site');
        } elseif ($area === null && !in_array($purpose, ['fragment', 'shared'], true)) {
            $this->blocks->source($source);
        } elseif ($source !== '') {
            throw new BlockError('view.source', $area === null ? 'У фрагмента нет источника данных' : "У шаблона «{$area}» нет источника данных: меню и контакты ставятся блоками");
        }
        if ($area !== null) {
            SiteBlocks::areAreasEnabled() || throw new BlockError('areas_off', 'Шаблоны шапки и подвала на этом сайте не включены. Ничего не изменено');
        }
        if ($purpose === 'page') {
            SiteBlocks::arePagesEnabled() || throw new BlockError('pages_off', 'Свои страницы записей на этом сайте не включены. Ничего не изменено');
            $this->blocks->pageSource($source) || throw new BlockError('view.source', PlaceStore::noPages($source));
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
        if ($view->purpose === 'insert' && array_filter([$parts['wrapper'] ?? null, $parts['empty'] ?? null])) {
            throw new BlockError('view.part', 'У вставки один текст — item, обёртки и пустого списка нет');
        }
        if (isset(PlaceStore::AREAS[$view->purpose]) && array_filter([$parts['wrapper'] ?? null, $parts['empty'] ?? null])) {
            throw new BlockError('view.part', 'У шапки и подвала один текст — item, обёртки и пустого списка нет');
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
     * @param bool $isListed шаблон назначают карточкой в списки темы; назначенный уже — узнаётся сам
     * @return list<\skeeks\siteblocks\template\Issue>
     */
    public function check(CmsSiteView $view, CmsSiteViewVersion $version, array $params = [], bool $isListed = false): array
    {
        $this->own($view, $version);

        if ($view->purpose === 'shared') {
            return $this->blocks->checkFiles($version->parts());
        }
        if ($view->purpose === 'fragment') {
            return $this->blocks->checkFragment($view->code, $version->parts(), $version->fragmentParams());
        }
        if ($view->purpose === 'page') {
            if ($view->source !== 'content') {
                return $this->blocks->checkPage($version->parts(), of: $view->source);
            }
            // Шаблон обязан подходить каждому виду содержимого, за которым он закреплён, а не только тому, что назван.
            $contents = array_values(array_unique([...(isset($params['content']) ? [$this->places()->contentId((string) $params['content'])] : []), ...$this->places()->contentsOf((int) $view->id)]));

            return $this->blocks->checkPage($version->parts(), $contents ?: [null]);
        }
        if (isset(PlaceStore::AREAS[$view->purpose])) {
            return $this->blocks->checkArea($view->purpose, $version->parts());
        }
        if ($view->purpose === 'insert') {
            return $this->blocks->checkInsert($view->source, $version->parts());
        }

        $issues = $this->blocks->checkParts($view->source, $version->parts(), $params);

        return $issues || !$isListed && !$this->places()->isListed((int) $view->id) ? $issues : $this->blocks->checkCard($view->source, $version->parts());
    }

    /**
     * Советы к шаблону: публикации они не мешают.
     *
     * @return list<\skeeks\siteblocks\template\Issue>
     */
    public function advice(CmsSiteView $view, CmsSiteViewVersion $version): array
    {
        $this->own($view, $version);

        return [...match (true) {
            $view->purpose === 'page' => $this->blocks->pageAdvice($version->parts(), $view->source),
            isset(PlaceStore::AREAS[$view->purpose]) => $this->blocks->areaAdvice($view->purpose, $version->parts()),
            default => [],
        }, ...$this->blocks->blockAdvice($version->parts())];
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
            // Шаблон без своего скрипта может вывести готовый фрагмент или карточку со скриптом: на страницах записей его раньше не было.
            $before = $guard ? $this->places()->scripts() : [];
            $view->current_version_id = $version->id;
            $this->save($view);
            $this->forget();
            $guard and $this->places()->judge($before, fn (string $js) => $guard('', $js));

            return true;
        });
    }

    /** Под замком шаблонов сайта, тем же, что у набора изменений. Занят — отказ, на сайте всё по-прежнему. */
    public function inTurn(callable $change): mixed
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

        return $time ? ' ('.implode(', ', array_filter([SiteTime::format((int) $time, 'd.m.Y H:i'), $user ? (string) $user->shortDisplayName : null])).')' : '';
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

        $places = $this->places();
        $key = ['place' => "block.$source", 'scope_type' => $scope, 'scope_id' => $scopeId];

        return $this->inTurn(function () use ($places, $key, $view) {
            $place = $places->find($key);
            if (!$place || !$place->is_active || (int) $place->cms_site_view_id !== (int) $view->id) {
                [$place, $version] = $places->draft($key, (int) $view->id, true);
                $places->point($place, (int) $version->id);
            }

            return $place;
        });
    }

    /** Шаблон страниц записей: у всего вида содержимого или у записей раздела вместе с подразделами. См. PlaceStore. */
    public function setPagePlace(CmsSiteView $view, string|int $content, string|int|null $section = null): CmsSiteViewPlace
    {
        $this->own($view);
        $key = $this->places()->pageKey($content, $section);
        $this->places()->set($key, $view);

        return $this->places()->find($key);
    }

    /** Выключенного места будто нет: действует место раздела выше, затем вида содержимого, затем штатная страница. Включить — назначить заново. */
    public function offPagePlace(string|int $content, string|int|null $section = null): bool
    {
        return $this->places()->set($this->places()->pageKey($content, $section), null);
    }

    /** @return list<CmsSiteViewPlace> места страниц этого сайта, и выключенные тоже */
    public function pagePlaces(string|int|null $content = null): array
    {
        $contentId = $content === null ? null : $this->places()->contentId((string) $content);
        $places = array_filter($this->places()->all(), fn ($row) => PlaceStore::contentOf($row) !== null && ($contentId === null || PlaceStore::contentOf($row) === $contentId));

        return array_values(array_map(fn ($row) => $this->places()->byId($row['id']), $places));
    }

    /** @return list<string> */
    public function pageWarnings(string|int $content): array
    {
        return $this->places()->pageWarnings($content);
    }

    /** @param list<int> $treeIds раздел записи и все над ним, ближайший первым @return array{id: int, code: string, source: string, purpose: string, version: int, active: bool}|null */
    public function pageFor(int $contentId, array $treeIds): ?array
    {
        return $this->places()->pageFor($contentId, $treeIds);
    }

    /** Шаблон шапки или подвала: всему сайту или разделу вместе с подразделами. См. PlaceStore. */
    public function setAreaPlace(CmsSiteView $view, string|int|null $section = null): CmsSiteViewPlace
    {
        $this->own($view);
        $key = $this->places()->areaKey($view->purpose, $section);
        $this->places()->set($key, $view);

        return $this->places()->find($key);
    }

    /** Выключенного места будто нет: действует место раздела выше, затем всего сайта, затем настройка темы. */
    public function offAreaPlace(string $area, string|int|null $section = null): bool
    {
        return $this->places()->set($this->places()->areaKey($area, $section), null);
    }

    /** @return list<string> почему назначенный шаблон может не подействовать */
    public function areaWarnings(string $area): array
    {
        return $this->places()->areaWarnings($area);
    }

    /** Код шаблона для блока без view. @param list<array{0: string, 1: int}> $scopes от узкого к общему */
    public function placed(string $source, array $scopes): ?string
    {
        return $this->places()->placed($source, $scopes);
    }

    /** Шаблоны блоков текста. Читаются все разом (load()), поэтому шапка, подвал и текст страницы вместе стоят одного запроса. */
    public function preload(array $codes): void
    {
        array_filter($codes) and $this->load();
    }

    /**
     * Указатели всех шаблонов сайта, места его шапки, подвала и карточек в списках — одним запросом, один раз за показ страницы. Текстов здесь нет: строки короткие.
     */
    private function load(): void
    {
        if ($this->fragments !== null) {
            return;
        }
        // Вставки — тем же запросом, если уже известно, что они у сайта есть. Базу здесь об этом не спрашивают: шаблоны читает и страница, где вставкам взяться негде.
        $hasInserts = $this->blocks->hasInserts($this->siteId, false);
        $rows = (new Query)->select(['v.id', 'v.code', 'v.source', 'v.purpose', 'v.current_version_id', 'v.is_active', 'place_id' => 'p.id', 'p.place', 'p.scope_type', 'p.scope_id', ...($hasInserts ? ['p.options'] : [])])
            ->from(['v' => CmsSiteView::tableName()])
            ->leftJoin(['p' => CmsSiteViewPlace::tableName()], ['and', 'p.cms_site_view_id = v.id', 'p.cms_site_id = v.cms_site_id', ['p.is_active' => 1], $hasInserts ? ['or', ['p.place' => PlaceStore::shared()], PlaceStore::insertWhere()] : ['p.place' => PlaceStore::shared()]])
            ->andWhere(['v.cms_site_id' => $this->siteId])->all(CmsSiteView::getDb());
        $this->published = $this->fragments = $this->areaRows = [];
        $this->insertRows = $hasInserts ? [] : null;
        foreach ($rows as $row) {
            $view = ['id' => (int) $row['id'], 'code' => $row['code'], 'source' => $row['source'], 'purpose' => $row['purpose'], 'version' => $this->versionOf($row), 'active' => (bool) $row['is_active']];
            $this->published[$row['code']] = $view;
            if ($view['purpose'] === 'fragment' && $view['active'] && $view['version']) {
                $this->fragments[$row['code']] = ['id' => $view['id'], 'version' => $view['version']];
            }
            if ($row['place_id'] && PlaceStore::insertOf($row) !== null) {
                $this->insertRows[] = ['id' => (int) $row['place_id'], 'place' => $row['place'], 'scope_type' => $row['scope_type'], 'scope_id' => (int) $row['scope_id'], 'on' => true, 'options' => $row['options'], 'view' => $view];
            } elseif ($row['place_id']) {
                $this->areaRows[] = ['id' => (int) $row['place_id'], 'place' => $row['place'], 'scope_type' => $row['scope_type'], 'scope_id' => (int) $row['scope_id'], 'on' => true, 'view' => $view];
            }
        }
        ksort($this->fragments);
    }

    /** Действующие места шапки, подвала и списков в том виде, в каком их отдаёт PlaceStore; черновиков мест здесь нет. @return list<array> */
    public function areaRows(): array
    {
        $this->load();

        return $this->areaRows;
    }

    /** Действующие вставки в том же виде; null — с шаблонами их не читали. @return list<array>|null */
    public function insertRows(): ?array
    {
        $this->load();

        return $this->insertRows;
    }

    /** Всё, что в шаблоне может смениться, одной строкой: редакция, включён ли, для чего он. Нет шаблона — пусто. */
    public function state(string $code): string
    {
        $this->load();

        return implode('|', array_map('strval', $this->published[$code] ?? []));
    }

    /** @return array<string, array{id: int, version: int}> опубликованные фрагменты: код => редакция */
    public function fragments(): array
    {
        $this->load();

        return $this->fragments;
    }

    /** @return array{id: int, code: string, source: string, purpose: string, version: int, active: bool} что видит посетитель; текст редакции — отдельно */
    public function published(string $code, string $source): array
    {
        $this->load();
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

    /** Опубликованные редакции этих шаблонов. @param list<string> $codes @return array<int, int> редакция => шаблон */
    public function versions(array $codes): array
    {
        $this->load();
        $result = [];
        foreach (array_intersect_key($this->published, array_flip($codes)) as $view) {
            $view['active'] && $view['version'] and $result[$view['version']] = $view['id'];
        }

        return $result;
    }

    /**
     * Тексты нескольких редакций одним запросом. Редакции, которой у шаблона нет, нет и в ответе.
     *
     * @param array<int, int> $versions редакция => шаблон
     * @param list<int> $known эти уже прочитаны
     * @return array<int, array<string, string>>
     */
    public function texts(array $versions, array $known = []): array
    {
        $result = [];
        foreach (CmsSiteViewVersion::find()->andWhere(['id' => array_values(array_diff(array_keys($versions), $known))])->all() as $version) {
            (int) $version->cms_site_view_id === (int) $versions[(int) $version->id] and $result[(int) $version->id] = $version->parts();
        }

        return $result;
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
        return $this->blocks->fragmentsOf(in_array($view->purpose, ['card', 'page', 'insert'], true) ? $view->source : null, $version->parts(), $version->fragmentParams(), $view->purpose);
    }

    /**
     * Всё, что выводится вместе с этими шаблонами: их фрагменты и карточки их блоков, какими они есть на сайте (с черновиками — какими станут).
     *
     * @param list<string> $codes
     * @return array<string, array{0: CmsSiteView, 1: CmsSiteViewVersion}>
     */
    public function reach(array $codes): array
    {
        $shown = $this->shown();
        $placed = null;
        $result = [];
        while ($codes) {
            $code = array_shift($codes);
            if (isset($result[$code]) || !isset($shown[$code])) {
                continue;
            }
            [$view, $version] = $result[$code] = $shown[$code];
            array_push($codes, ...$this->fragmentsOf($view, $version));
            array_push($codes, ...$this->cards($view->purpose === 'fragment' ? [] : $this->blocks->templateTags($version->parts()), $placed));
        }

        return $result;
    }

    /**
     * Карточки, которые могут вывести эти блоки. Какое из мест подойдёт блоку без view, решит страница: считаются все.
     *
     * @param list<\skeeks\siteblocks\html\BlockTag> $tags
     * @param list<array>|null $placed места сайта, прочитанные раньше
     * @return list<string>
     */
    public function cards(array $tags, ?array &$placed = null): array
    {
        $codes = [];
        foreach ($tags as $tag) {
            if (isset($tag->attributes['view'])) {
                $codes[] = $tag->attributes['view'];
                continue;
            }
            foreach ($placed ??= $this->places()->all() as $row) {
                $row['on'] && PlaceStore::sourceOf($row) === ($tag->attributes['type'] ?? null) and $codes[] = $row['view']['code'];
            }
        }

        return $codes;
    }

    /** @return list<string> готовые части страницы, стоящие в этой редакции */
    public function pageParts(CmsSiteViewVersion $version, string $source = 'content'): array
    {
        return $this->blocks->pageParts($version->parts(), $source);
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

    /** Отпечаток всего, что выводится вместе с этим шаблоном: его редакция, фрагменты, карточки его блоков. Пусто — шаблон не действует. @param array|null $view строка места */
    public function fingerprint(?array $view): string
    {
        if (!$view || !$view['active'] || !$view['version']) {
            return '';
        }

        return $this->prints[$view['code']] ??= (function () use ($view) {
            $versions = array_map(fn ($pair) => (int) $pair[1]->id, $this->reach([$view['code']]));
            ksort($versions);

            return $view['code'].serialize($versions);
        })();
    }

    public function forget(): void
    {
        $this->prints = [];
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
