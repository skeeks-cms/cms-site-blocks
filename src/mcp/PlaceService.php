<?php
namespace skeeks\siteblocks\mcp;

use skeeks\cms\models\CmsContent;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\services\PlaceStore;
use yii\base\UserException;

/** Инструменты cms_view_place_*: какой шаблон где стоит. Правила — в PlaceStore и ChangeSets. */
final class PlaceService extends Service
{
    public function list(array $arguments): array
    {
        $this->only($arguments, ['place_id', 'content', 'change_set_id', 'limit', 'offset', 'cms_site_id']);
        $this->site($arguments);
        $setId = $this->number($arguments, 'change_set_id');
        $sets = $setId === null ? null : $this->sets();
        $set = $sets?->find($setId);
        $drafts = $set ? $sets->placeDrafts($set) : [];
        $live = $this->blocks()->views()->places();
        $places = $set ? $sets->after($set)->views()->places() : $live;
        [$limit, $offset] = $this->page($arguments);
        if (($id = $this->number($arguments, 'place_id')) !== null) {
            return $this->history($places, $id, $drafts, $limit, $offset);
        }
        $content = $this->text($arguments, 'content');
        $contentId = $content === null ? null : $places->contentId($content);
        $rows = array_values(array_filter($places->all(), fn ($row) => $contentId === null || PlaceStore::contentOf($row) === $contentId || $row['scope_type'] === 'content' && $row['scope_id'] === $contentId));
        $idle = $places->idle();

        return ['items' => array_map(fn ($row) => $this->data($places, $row, $drafts) + (isset($idle[$row['id']]) ? ['works' => false, 'warning' => $idle[$row['id']]] : ['works' => $row['on']]), array_slice($rows, $offset, $limit)),
            'total' => count($rows), 'limit' => $limit, 'offset' => $offset,
            'message' => 'Действует место ближайшего вверх раздела, затем общее; у бренда и коллекции — своё место записи (record), затем общее. Общее у страниц записей — их вида содержимого, у шапки (header), подвала (footer) и карточки в списках (list) — всего сайта. Места нет — страницу, шапку, подвал или карточку выводит тема.'];
    }

    private function history(PlaceStore $places, int $id, array $drafts, int $limit, int $offset): array
    {
        $place = $places->byId($id);
        $codes = [];

        return ['id' => $id, 'title' => PlaceStore::title($place), 'revision' => isset($drafts[$id]) ? "draft-{$drafts[$id]}" : PlaceStore::revision($place), 'limit' => $limit, 'offset' => $offset, 'items' => array_map(function ($version) use ($place, $drafts, $id, &$codes) {
            $codes[$version->cms_site_view_id] ??= CmsSiteView::find()->select('code')->andWhere(['id' => $version->cms_site_view_id])->scalar() ?: null;

            return ['version' => (int) $version->version, 'view' => $version->is_active ? $codes[$version->cms_site_view_id] : null, 'is_active' => (bool) $version->is_active, 'is_current' => (int) $version->id === (int) $place->current_version_id,
                'is_draft' => (int) $version->id === ($drafts[$id] ?? 0), 'created_at' => $version->created_at === null ? null : (int) $version->created_at, 'created_by' => self::person($version->created_by), 'client' => $version->client];
        }, $places->history($place, $limit, $offset)), 'message' => 'Записи, которых на сайте не было, — черновики наборов.'];
    }

    /** @param array $row PlaceStore::all() @param array<int, int> $drafts */
    private function data(PlaceStore $places, array $row, array $drafts): array
    {
        $place = $places->byId($row['id']);
        $contentId = PlaceStore::contentOf($row) ?? ($row['scope_type'] === 'content' ? $row['scope_id'] : null);
        $tree = $row['scope_type'] === 'tree' ? CmsTree::findOne($row['scope_id']) : null;
        $record = PlaceStore::recordOf($row);

        return ['id' => $row['id'], 'place' => PlaceStore::areaOf($row) ?? (PlaceStore::listOf($row) !== null ? 'list' : (PlaceStore::sourceOf($row) !== null ? 'block' : 'page')), 'title' => PlaceStore::title($row), 'source' => PlaceStore::sourceOf($row) ?? PlaceStore::listOf($row) ?? PlaceStore::pageOf($row), 'content' => $contentId ? CmsContent::find()->select('code')->andWhere(['id' => $contentId])->scalar() ?: null : null,
            'section' => $tree ? (string) $tree->dir : null, 'view' => $row['on'] ? $row['view']['code'] : null, 'is_active' => $row['on'], 'revision' => isset($drafts[$row['id']]) ? "draft-{$drafts[$row['id']]}" : PlaceStore::revision($place)]
            + ($row['scope_type'] === 'record' ? ['record' => ['id' => $row['scope_id'], 'code' => $record?->code, 'name' => $record ? (string) $record->name : null]] : [])
            + (isset($drafts[$row['id']]) ? ['is_draft' => true, 'published_view' => $place->is_active ? CmsSiteView::find()->select('code')->andWhere(['id' => $place->cms_site_view_id])->scalar() ?: null : null] : [])
            + ['changed_at' => $place->currentVersion?->created_at === null ? null : (int) $place->currentVersion->created_at, 'changed_by' => self::person($place->currentVersion?->created_by)];
    }

    public function set(array $arguments): array
    {
        $this->only($arguments, ['place', 'content', 'section', 'source', 'record', 'view', 'is_active', 'revision', 'change_set_id', 'check', 'cms_site_id']);
        $this->assertUser();
        $this->site($arguments);
        $places = $this->blocks()->views()->places();
        $places->client = $this->client();
        $key = $this->key($arguments, $places);
        $active = $arguments['is_active'] ?? true;
        $code = $this->text($arguments, 'view');
        if (!is_bool($active) || !is_bool($arguments['check'] ?? false)) {
            throw new UserException('is_active и check — true или false');
        }
        if ($active === ($code === null)) {
            throw new UserException($active ? 'Нужен view — код шаблона. Чтобы выключить место, передайте is_active=false без view' : 'is_active=false выключает место: view в этом вызове не нужен');
        }
        $revision = $arguments['revision'] ?? '';
        if (!is_string($revision)) {
            throw new UserException('revision — строка из cms_view_place_list; у нового места её нет');
        }
        $setId = $this->number($arguments, 'change_set_id');
        $check = $arguments['check'] ?? false;
        if ($setId !== null) {
            if ($check) {
                throw new UserException('check нужен без набора. Что изменит набор, показывает cms_change_set_validate');
            }
            $sets = $this->sets();
            $result = $sets->putPlace($setId, $key, $code, $revision);
            $set = $sets->find($setId);

            return ['state' => 'draft', 'changed' => $result['changed'], 'title' => PlaceStore::title($key), 'view' => $code, 'revision' => $result['item'] ? \skeeks\siteblocks\changes\PlaceKind::draftRevision($result['item']) : $revision, 'change_set' => ChangeSetService::brief($set)]
                + $this->effect($this->blocks(), $sets->after($set), $set) + self::warn($code === null ? [] : $this->warnings($sets->after($set)->views()->places(), $key))
                + ['message' => $result['changed'] ? 'Изменён черновик набора, сайт прежний. Проверить — cms_change_set_validate, посмотреть на страницах — cms_change_set_preview.' : 'Так и есть, ничего не изменено.'];
        }
        $view = $code === null ? null : ($this->blocks()->views()->find($code) ?? throw self::viewUnknown($code));
        // Посчитать «после» можно только до правки: черновиком, который тут же отменяется.
        $effect = [];
        $changed = false;
        $guard = fn (string $js) => $this->access()->assert(\skeeks\siteblocks\changes\ChangeSets::SCRIPT, 'на страницах, которые выводят шаблоны по местам, появится скрипт, которого там сейчас нет');
        $transaction = CmsSiteView::getDb()->beginTransaction();
        try {
            // Первым действием: прочитанное до замка — снимок базы, в котором чужого назначения ещё нет.
            $this->blocks()->views()->lock();
            $worked = (bool) $places->find($key)?->is_active;
            if ($changed = $places->set($key, $view, $revision, $guard)) {
                // Прежнее состояние одного этого места: запись истории перед новой; места не было или оно было выключено — 0.
                $place = $places->find($key);
                $before = $this->blocks()->withDrafts([], [(int) $place->id => $worked ? (int) $places->history($place, 1, 1)[0]->id : 0]);
                $effect = $this->effect($before, $this->blocks()->withDrafts([]));
            }
            $check ? $transaction->rollBack() : $transaction->commit();
        } catch (\Throwable $error) {
            $transaction->isActive and $transaction->rollBack();
            throw $error;
        } finally {
            $this->blocks()->views()->forget();
        }
        return ['state' => $check ? 'check' : 'published', 'changed' => $changed && !$check, 'title' => PlaceStore::title($key), 'view' => $code, 'revision' => $check ? $revision : PlaceStore::revision($places->find($key))] + $effect + self::warn($view ? $this->warnings($places, $key) : [])
            + ['message' => match (true) {
                !$changed => 'Так и есть, ничего не изменено.',
                $check => 'Ничего не изменено: это проверка. Чтобы применить, повторите без check.'.(PlaceStore::contentOf($key) !== null || PlaceStore::sourceOf($key) !== null ? '' : ' Посмотреть новое на страницах до публикации можно только набором: change_set_id, затем cms_change_set_preview.'),
                PlaceStore::listOf($key) !== null && $code !== null => 'Видно на сайте сразу: это карточка во всех списках, какие выводит тема'.($key['scope_id'] ? ' в этом разделе' : '').'. Из шаблона взята часть item с её CSS и фрагментами; сетка, число колонок, фильтр и подгрузка — темы, обёртка и скрипт шаблона не участвуют. Вернуть карточку темы — is_active=false с revision из этого ответа.',
                default => 'Видно на сайте сразу. Вернуть — назначить прежний шаблон или выключить место с revision из этого ответа.',
            }];
    }

    private function key(array $arguments, PlaceStore $places): array
    {
        $kind = $this->text($arguments, 'place') ?? 'page';
        $ref = function (string $name) use ($arguments): ?string {
            $value = $arguments[$name] ?? null;

            return is_int($value) ? (string) $value : $this->text($arguments, $name);
        };
        [$content, $section, $source, $record] = [$ref('content'), $ref('section'), $this->text($arguments, 'source'), $ref('record')];
        $isRecords = $kind === 'page' && $source !== null && $source !== 'content';
        $record !== null && !$isRecords and throw new UserException('record — один бренд или одна коллекция, вместе с place=page и source=brand или collection. У записей содержимого шаблон назначают разделу: section');
        $isRecords && ($content !== null || $section !== null) and throw new UserException("У страниц source=$source нет ни content, ни section: шаблон назначают всем или одной записи — record, код или номер");

        return match ($kind) {
            'page' => $isRecords ? $places->recordKey($source, $record) : $places->pageKey($content ?? throw new UserException('Нужен content — вид содержимого, чьи страницы выводит шаблон, или source=brand, collection — страницы брендов и коллекций'), $section),
            'header', 'footer' => $content !== null || $source !== null ? throw new UserException("У place=$kind нет ни content, ни source: место — весь сайт или раздел (section)") : $places->areaKey($kind, $section),
            'block' => $places->blockKey($source ?? throw new UserException('Нужен source — источник блоков, например content'), $content, $section),
            'list' => $content !== null ? throw new UserException('У place=list нет content: место — все списки сайта или раздел (section)') : $places->listKey($source ?? throw new UserException('Нужен source — чья карточка: '.implode(', ', array_keys(PlaceStore::LISTS))), $section),
            default => throw new UserException('place: page — страницы записей, header — шапка, footer — подвал, list — карточка в списках магазина, block — блоки без view'),
        };
    }

    /** Почему назначенный шаблон может не подействовать. @return list<string> */
    private function warnings(PlaceStore $places, array $key): array
    {
        $area = PlaceStore::areaOf($key);
        $contentId = PlaceStore::contentOf($key);
        $list = PlaceStore::listOf($key);

        return match (true) {
            $area !== null => $places->areaWarnings($area),
            $list !== null => $places->listWarnings($list),
            $contentId !== null => $places->pageWarnings((string) $contentId),
            PlaceStore::pageOf($key) !== null => $places->recordWarnings($key),
            default => [],
        };
    }

    private static function warn(array $warnings): array
    {
        return $warnings ? ['warnings' => $warnings] : [];
    }
}
