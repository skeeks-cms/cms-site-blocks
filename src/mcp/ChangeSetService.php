<?php
namespace skeeks\siteblocks\mcp;

use skeeks\siteblocks\changes\ChangeSets;
use skeeks\siteblocks\changes\Diff;
use skeeks\siteblocks\models\CmsSiteChangeSet;
use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\Period;
use skeeks\siteblocks\preview\PreviewLink;
use yii\base\UserException;
use yii\web\ForbiddenHttpException;

/** Инструменты cms_change_set_*: параметры, права и ответы. Правила — в changes\ChangeSets. */
final class ChangeSetService extends Service
{
    private const MAX_LINKS = 10;

    /** Что нужно знать после каждой правки. */
    public static function brief(CmsSiteChangeSet $set): array
    {
        return ['id' => (int) $set->id, 'name' => $set->name, 'status' => $set->status, 'change_set_state' => (int) $set->draft_state];
    }

    /** Чего набор не держит: об этом узнают до публикации, а не после возврата. */
    private function outside(): string
    {
        $sources = $this->blocks()->sourceCodes();

        return 'Контакты, логотип, часы, формы, '.(in_array('brand', $sources, true) ? 'склады и настройки магазина, описания и картинки брендов и коллекций, ' : '').'font_css, файлы и новые разделы'
            .' в набор не входят: на сайте они меняются сразу, и возврат набора их не вернёт. Новый раздел создайте с publish=false и включите после публикации.';
    }

    private function data(CmsSiteChangeSet $set): array
    {
        return self::brief($set) + ['status_name' => CmsSiteChangeSet::STATUSES[$set->status], 'client' => $set->client, 'created_at' => (int) $set->created_at, 'created_by' => self::person($set->created_by),
            'published_at' => $set->published_at ? (int) $set->published_at : null, 'published_by' => self::person($set->published_by), 'returned_at' => $set->returned_at ? (int) $set->returned_at : null, 'returned_by' => self::person($set->returned_by)];
    }

    public function list(array $arguments): array
    {
        $this->only($arguments, ['status', 'limit', 'offset', 'cms_site_id']);
        $status = $this->text($arguments, 'status');
        if ($status !== null && !isset(CmsSiteChangeSet::STATUSES[$status])) {
            throw new UserException('status: '.implode(', ', array_keys(CmsSiteChangeSet::STATUSES)));
        }
        [$limit, $offset] = $this->page($arguments, 20);
        $query = CmsSiteChangeSet::find()->andWhere(['cms_site_id' => (int) $this->site($arguments)->id])->andFilterWhere(['status' => $status]);
        $total = (int) (clone $query)->count();
        $sets = $query->orderBy(['id' => SORT_DESC])->limit($limit)->offset($offset)->all();
        $counts = $sets ? CmsSiteChangeSetItem::find()->select(['total' => 'COUNT(*)', 'cms_site_change_set_id'])->andWhere(['cms_site_change_set_id' => array_column($sets, 'id')])->groupBy('cms_site_change_set_id')->indexBy('cms_site_change_set_id')->asArray()->all() : [];

        return ['items' => array_map(fn ($set) => $this->data($set) + ['items_count' => (int) ($counts[$set->id]['total'] ?? 0)], $sets), 'total' => $total, 'limit' => $limit, 'offset' => $offset];
    }

    public function save(array $arguments): array
    {
        $this->only($arguments, ['change_set_id', 'change_set_state', 'name', 'remove_item', 'accept', 'add_view', 'close', 'cms_site_id']);
        $this->assertUser();
        $this->site($arguments);
        $sets = $this->sets();
        $id = $this->number($arguments, 'change_set_id');
        $actions = array_values(array_filter(['name', 'remove_item', 'accept', 'add_view', 'close'], fn ($name) => ($arguments[$name] ?? null) !== null && $arguments[$name] !== false));
        if (count($actions) !== 1) {
            throw new UserException('За один вызов — одно действие: name (создать или переименовать), remove_item, accept, add_view, close');
        }
        if ($id === null) {
            if ($actions !== ['name']) {
                throw new UserException('Нужен change_set_id. Новый набор создаётся с одним name');
            }
            [$set, $repeated] = $sets->create($this->text($arguments, 'name', true));

            return ['state' => 'draft', 'change_set' => self::brief($set), 'already_exists' => $repeated,
                'message' => 'Набор готов. Передавайте change_set_id='.$set->id.' в cms_view_draft_save, cms_view_place_set, cms_html_patch, cms_section_save, cms_section_order, cms_section_split, cms_tree_update, cms_content_element_update и cms_theme_update: меняется черновик, а не сайт.'];
        }
        if ($actions === ['add_view']) {
            $add = is_array($arguments['add_view']) ? $arguments['add_view'] : throw new UserException('add_view — {"code": "post-card", "version": 3}');
            $views = $this->blocks()->views();
            $code = (string) $this->text($add, 'code', true);
            $view = $views->find($code) ?? throw self::viewUnknown($code);
            $set = $sets->putView($id, fn () => [$view, $views->version($view, (int) $this->number($add, 'version', true))])['set'];
        } else {
            $state = $this->number($arguments, 'change_set_state', true);
            $accept = $arguments['accept'] ?? null;
            $set = match ($actions[0]) {
                'name' => $sets->rename($id, $state, $this->text($arguments, 'name', true)),
                'remove_item' => $sets->removeItem($id, $state, $this->number($arguments, 'remove_item', true)),
                'close' => $sets->close($id, $state),
                'accept' => is_array($accept) ? $sets->accept($id, $state, $this->number($accept, 'item', true), $this->text($accept, 'published_revision', true)) : throw new UserException('accept — {"item": 5, "published_revision": "12-9f8e…"} из cms_change_set_diff'),
            };
        }

        return ['state' => 'draft', 'change_set' => self::brief($set), 'message' => 'Сайт не изменился.'];
    }

    public function diff(array $arguments): array
    {
        $this->only($arguments, ['change_set_id', 'item', 'part', 'text_offset', 'cms_site_id']);
        $this->site($arguments);
        $sets = $this->sets();
        $set = $sets->find($this->number($arguments, 'change_set_id', true));
        $only = $this->number($arguments, 'item');
        if ($only !== null) {
            return $this->itemTexts($sets, $set, $only, $arguments);
        }
        $items = [];
        foreach ($set->items as $item) {
            if (!$sets->canRead($item)) {
                // Набор не открывает того, чего ключу не видно: ни названия, ни текста.
                $items[] = ['item' => (int) $item->id, 'kind' => $item->kind, 'hidden' => true, 'message' => 'Нет права '.$sets->kind($item)->right($item, 'read')];
                continue;
            }
            $items[] = $this->itemData($sets, $set, $item);
        }

        return ['change_set' => $this->data($set), 'items' => $items, 'message' => 'Тексты целиком — с item. Черновик правьте от его revision.'];
    }

    private function itemData(ChangeSets $sets, CmsSiteChangeSet $set, CmsSiteChangeSetItem $item): array
    {
        $kind = $sets->kind($item);
        $data = ['item' => (int) $item->id, 'kind' => $item->kind, 'title' => $kind->title($item), 'client' => $item->client, 'updated_at' => (int) $item->updated_at, 'updated_by' => self::person($item->updated_by)];
        try {
            $texts = $kind->texts($item);
            $parts = [];
            foreach (array_keys($texts['draft'] + $texts['published']) as $part) {
                [$was, $new] = [$texts['published'][$part] ?? null, $texts['draft'][$part] ?? null];
                $was === $new or $parts[$part] = Diff::short((string) $was, (string) $new) + ($new === null ? ['draft_is_unset' => true] : []);
            }

            return $data + $kind->describe($item) + ($item->kind === 'text' ? ['revision' => ChangeSets::draftRevision($item)] : []) + ['published_revision' => $kind->state($item), 'differs' => (bool) $parts, 'changes' => (object) $parts]
                + ($set->status === CmsSiteChangeSet::OPEN && !$kind->isBase($item) && !$kind->isDraft($item) ? ['conflict' => 'На сайте с тех пор изменили: '.$kind->author($item)] : []);
        } catch (\skeeks\siteblocks\changes\ChangeError $error) {
            return $data + ['conflict' => $error->getMessage()];
        }
    }

    private function itemTexts(ChangeSets $sets, CmsSiteChangeSet $set, int $id, array $arguments): array
    {
        foreach ($set->items as $item) {
            if ((int) $item->id === $id) {
                $sets->assertRight($item, 'read');
                $texts = $sets->kind($item)->texts($item);
                $parts = array_keys($texts['draft'] + $texts['published']);
                $part = $this->text($arguments, 'part') ?? $parts[0];
                if (!in_array($part, $parts, true)) {
                    throw new UserException('part: '.implode(', ', $parts));
                }
                $offset = $this->number($arguments, 'text_offset') ?? 0;
                // Два текста в ответе: на каждый — половина предела.
                $cut = function (?string $text) use ($offset) {
                    return $text === null ? null : self::slice($text, $offset);
                };

                return ['change_set' => self::brief($set)] + $this->itemData($sets, $set, $item) + ['part' => $part, 'parts' => $parts, 'draft' => $cut($texts['draft'][$part] ?? null), 'published' => $cut($texts['published'][$part] ?? null)];
            }
        }
        throw new UserException("Предмета #$id в наборе нет");
    }

    public function validate(array $arguments): array
    {
        $this->only($arguments, ['change_set_id', 'cms_site_id']);
        $this->site($arguments);
        $sets = $this->sets();
        $set = $sets->find($this->number($arguments, 'change_set_id', true));
        $result = $sets->validate($set);
        $errors = array_map(fn ($error) => is_string($error) ? ['message' => $error] : ['view' => $error['code']] + self::issues([$error['issue']])[0], $result['errors']);
        $valid = !$errors && !$result['conflicts'];

        return ['valid' => $valid, 'change_set' => self::brief($set), 'conflicts' => $result['conflicts'], 'errors' => $errors, 'warnings' => $result['warnings']] + $this->pages($sets, $set)
            + ($set->status === CmsSiteChangeSet::OPEN ? ['not_in_set' => $this->outside()] : []) + ['message' => $valid ? 'Набор можно публиковать.'.($result['warnings'] ? ' Прочитайте warnings: там то, что посетитель увидит не так, как задумано.' : '') : 'Набор не опубликуется, пока есть conflicts или errors.'];
    }

    /** Записи, страницы которых изменит набор, шапка и подвал; пусто — ни шаблонов, ни мест в нём нет. */
    private function pages(ChangeSets $sets, CmsSiteChangeSet $set): array
    {
        $kinds = array_column($set->items, 'kind');

        return $set->status === CmsSiteChangeSet::OPEN && (in_array('view', $kinds, true) || in_array('view_place', $kinds, true)) ? $this->effect($this->blocks(), $sets->after($set), $set) : [];
    }

    public function preview(array $arguments): array
    {
        $this->only($arguments, ['change_set_id', 'object', 'id', 'url', 'at', 'cms_site_id']);
        $site = $this->site($arguments);
        $sets = $this->sets();
        $set = $sets->find($this->number($arguments, 'change_set_id', true));
        if ($set->status !== CmsSiteChangeSet::OPEN) {
            throw new UserException("Набор «{$set->name}» ".CmsSiteChangeSet::STATUSES[$set->status].': черновиков, которые можно посмотреть, в нём нет');
        }
        // На странице видно всё сразу, поэтому нужны права на чтение каждого предмета.
        $sets->assertRights($set->items, 'read');
        $sets->assertFits($set);
        $at = $this->text($arguments, 'at');
        $moment = $at === null ? null : Period::moment('at', $at);
        $pages = [];
        $links = [];
        $object = $this->text($arguments, 'object');
        if (($url = $this->text($arguments, 'url')) !== null) {
            $object === null && !isset($arguments['id']) || throw new UserException('Или url, или object и id');
            $links[] = ['title' => $url, 'url' => PreviewLink::sign($set, self::address($url, (string) $site->url), $moment)];
        } elseif ($object !== null) {
            if (!$this->access()->has($object === 'cms_content_element' ? 'cms.content.read' : 'cms.tree.read')) {
                throw new ForbiddenHttpException("Нет права читать $object");
            }
            $pages[] = $this->record($object, $this->number($arguments, 'id', true));
        } else {
            foreach ($set->items as $item) {
                $page = count($pages) < self::MAX_LINKS ? $sets->kind($item)->page($item) : null;
                if ($page) {
                    $pages[implode(':', $page)] = $this->record(...$page);
                }
            }
            // Страницу записи смотрят на записи: самой длинной, без картинки и обычной.
            $effect = count($pages) < self::MAX_LINKS ? $this->pages($sets, $set) : [];
            foreach (array_slice($effect['pages']['examples'] ?? [], 0, self::MAX_LINKS - count($pages)) as $example) {
                $pages['cms_content_element:'.$example['id']] ??= $this->record('cms_content_element', $example['id']);
            }
            // Шапка стоит везде: её смотрят на главной, на внутренней странице, на записи и там, где раздела нет.
            foreach ($effect['look'] ?? [] as $page) {
                if (count($pages) + count($links) >= self::MAX_LINKS) {
                    break;
                }
                if ($page['object'] === null) {
                    $links[] = ['title' => $page['why'], 'url' => PreviewLink::sign($set, $page['url'], $moment)];
                } else {
                    $pages["{$page['object']}:{$page['id']}"] ??= $this->record($page['object'], $page['id']);
                }
            }
            if (!$pages && !$links && $site->rootCmsTree) {
                $pages[] = $site->rootCmsTree;
            }
        }
        // Страницы без раздела — после остальных.
        $links = [...array_values(array_map(fn ($page) => ['title' => (string) $page->name, 'url' => PreviewLink::sign($set, (string) $page->getUrl(true), $moment)] + ($page->active === 'Y' ? [] : ['warning' => $page instanceof \skeeks\cms\models\CmsTree ? 'Раздел выключен: его нет в меню, списках и карте сайта, но по прямому адресу он открывается' : 'Запись выключена: посетителю она не открывается, не откроется и здесь']), $pages)), ...$links];

        $scripts = $sets->hasNewScripts($set);
        $warnings = $sets->assetWarnings($set);

        return ['state' => 'draft', 'change_set' => self::brief($set), 'links' => $links, 'expires_at' => time() + PreviewLink::SECONDS] + ($warnings ? ['warnings' => $warnings] : []) + ['sandbox' => $scripts, 'not_in_set' => $this->outside(),
            'message' => ($scripts ? 'В наборе есть новый скрипт, поэтому страница открывается в песочнице: скрипт работает, но шрифты и значки с самого сайта не загрузятся, а формы не отправятся. ' : '').'Ссылки открываются без входа 30 минут, показывают сайт с черновиками набора и ничего не меняют. Ссылки внутри страницы ведут на обычный сайт. Фильтр каталога, похожие товары и другие части, которые страница догружает сама, в просмотре пусты: проверьте их после публикации.'];
    }

    /** Адрес страницы этого сайта, полный или от корня; чужой — отказ. */
    private static function address(string $url, string $site): string
    {
        $path = str_starts_with($url, "$site/") ? substr($url, strlen($site)) : $url;
        // «//» и «/\» браузер читает как другой сайт.
        if (strlen($path) > 2000 || !mb_check_encoding($path, 'UTF-8') || !Pcre::match('~^/(?![/\\\\])[^\x00-\x20\x7F\\\\]*$~D', $path)) {
            throw new UserException('url — страница этого сайта от корня, например /~search?q=окна');
        }
        parse_str((string) parse_url($path, PHP_URL_QUERY), $query);
        if (isset($query[PreviewLink::PARAM])) {
            throw new UserException('url — обычный адрес страницы, а не ссылка просмотра');
        }

        return $site.$path;
    }

    public function publish(array $arguments): array
    {
        $this->only($arguments, ['change_set_id', 'change_set_state', 'revert', 'except', 'confirm', 'return_state', 'cms_site_id']);
        $this->assertUser();
        $this->site($arguments);
        $sets = $this->sets();
        $id = $this->number($arguments, 'change_set_id', true);
        if (empty($arguments['revert'])) {
            if (!empty($arguments['except']) || !empty($arguments['confirm']) || !empty($arguments['return_state'])) {
                throw new UserException('except, confirm и return_state нужны только для возврата: revert=true');
            }
            [$set, $repeated] = $sets->publish($id, $this->number($arguments, 'change_set_state', true));

            return ['state' => 'published', 'changed' => !$repeated, 'change_set' => self::brief($set), 'message' => $repeated ? 'Набор уже опубликован, ничего не изменилось.' : 'Весь набор на сайте. Вернуть его целиком — cms_change_set_publish с revert=true.'];
        }
        $except = $arguments['except'] ?? [];
        if (!is_array($except) || array_filter($except, fn ($item) => !is_int($item))) {
            throw new UserException('except — список номеров предметов из cms_change_set_diff');
        }
        $result = $sets->revert($id, $except, $this->text($arguments, 'return_state'), ($arguments['confirm'] ?? false) === true);
        $data = ['state' => 'published', 'changed' => $result['returned'] && $result['state'] !== '', 'change_set' => self::brief($result['set'])];
        if (!$result['returned']) {
            return $data + ['requires_confirmation' => true, 'later_changes' => $result['later'], 'warnings' => $result['warnings'], 'return_state' => $result['state'],
                'message' => 'После публикации на сайте меняли то же самое, или возврат заденет страницы вне набора. Ничего не изменено. Покажите later_changes и warnings пользователю; если он согласен, повторите с confirm=true и return_state из этого ответа. Чтобы оставить ручную правку, перечислите её предметы в except.'];
        }

        return $data + ['message' => $result['state'] === '' ? 'Набор уже возвращён, ничего не изменилось.' : 'Прежнее состояние возвращено. То, что было до возврата, осталось в истории. Второй раз этот набор не публикуется: чтобы включить те же изменения снова, соберите их в новый набор (cms_change_set_save с name).'];
    }
}
