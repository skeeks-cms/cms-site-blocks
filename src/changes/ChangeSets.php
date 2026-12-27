<?php
namespace skeeks\siteblocks\changes;

use skeeks\cms\revision\RevisionException;
use skeeks\cms\revision\Revisions;
use skeeks\cms\revision\TextPatch;
use skeeks\siteblocks\models\CmsSiteChangeSet;
use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewVersion;
use skeeks\siteblocks\js\PageScript;
use skeeks\siteblocks\security\Executable;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\theme\Palette;
use skeeks\siteblocks\theme\SharedAssets;
use skeeks\siteblocks\template\Issue;
use yii\caching\TagDependency;
use yii\db\Connection;
use yii\db\Query;

/**
 * Наборы изменений одного сайта. Правки идут в черновики; публикация и возврат — одна транзакция на весь набор.
 *
 * Порядок замков один для всех: именованные замки текстов → строки текстов → строка набора → строки шаблонов сайта. Правка
 * черновика берёт только строку набора.
 */
final class ChangeSets
{
    public const MAX_ITEMS = 100;
    public const SCRIPT = 'cms.view.script';

    /** @var array<string, ItemKind> */
    private array $kinds;
    private readonly Revisions $revisions;
    private readonly Connection $db;

    /** @param string $client программа, которая меняет набор */
    public function __construct(private readonly SiteBlocks $blocks, private readonly int $siteId, private readonly Access $access, private readonly string $client = '')
    {
        $this->revisions = Revisions::instance() ?? throw new ChangeError('no_history', 'История текстов на этом сайте выключена, без неё набор нельзя вернуть');
        $this->kinds = ['view' => new ViewKind($blocks->views($siteId)), 'text' => new TextKind($this->revisions, $siteId)];
        $this->db = CmsSiteChangeSet::getDb();
    }

    public function kind(CmsSiteChangeSetItem $item): ItemKind
    {
        return $this->kinds[$item->kind] ?? throw new ChangeError('no_kind', "Вид предмета «{$item->kind}» не подключён");
    }

    private function texts(): TextKind
    {
        return $this->kinds['text'];
    }

    // ---------- сам набор ----------

    public function find(int $id): CmsSiteChangeSet
    {
        return CmsSiteChangeSet::find()->andWhere(['id' => $id, 'cms_site_id' => $this->siteId])->one() ?? throw new ChangeError('no_set', "Набора #$id на этом сайте нет");
    }

    /** @return array{0: CmsSiteChangeSet, 1: bool} набор и «такой пустой уже есть»: повтор вызова второго не создаёт */
    public function create(string $name): array
    {
        $userId = (int) (\Yii::$app->has('user') && !\Yii::$app->user->isGuest ? \Yii::$app->user->id : 0);
        $same = CmsSiteChangeSet::find()->alias('s')->leftJoin(['i' => CmsSiteChangeSetItem::tableName()], 'i.cms_site_change_set_id = s.id')
            ->andWhere(['s.cms_site_id' => $this->siteId, 's.name' => trim($name), 's.status' => CmsSiteChangeSet::OPEN, 's.created_by' => $userId ?: null, 's.client' => $this->client, 'i.id' => null])->limit(1)->one();
        if ($same) {
            return [$same, true];
        }
        $set = new CmsSiteChangeSet(['cms_site_id' => $this->siteId, 'name' => $name, 'client' => $this->client, 'status' => CmsSiteChangeSet::OPEN, 'draft_state' => 1, 'preview_key' => bin2hex(random_bytes(32))]);
        $this->save($set);

        return [$set, false];
    }

    public function rename(int $setId, int $state, string $name): CmsSiteChangeSet
    {
        return $this->change($setId, $state, function (CmsSiteChangeSet $set) use ($name) {
            $changed = $set->name !== trim($name);
            $set->name = $name;

            return $changed;
        });
    }

    /** Черновики остаются в истории набора, публиковать его уже нельзя. */
    public function close(int $setId, int $state): CmsSiteChangeSet
    {
        return $this->change($setId, $state, function (CmsSiteChangeSet $set) {
            $this->assertRights($set->items, 'write');
            $set->status = CmsSiteChangeSet::CLOSED;

            return true;
        });
    }

    public function removeItem(int $setId, int $state, int $itemId): CmsSiteChangeSet
    {
        return $this->change($setId, $state, function (CmsSiteChangeSet $set) use ($itemId) {
            $item = $this->item($set, $itemId);
            $this->assertRight($item, 'write');

            return (bool) $item->delete();
        });
    }

    /** Черновик верен и поверх нынешнего состояния сайта: его видели. */
    public function accept(int $setId, int $state, int $itemId, string $live): CmsSiteChangeSet
    {
        return $this->change($setId, $state, function (CmsSiteChangeSet $set) use ($itemId, $live) {
            $item = $this->item($set, $itemId);
            $this->assertRight($item, 'write');
            $now = $this->kind($item)->state($item);
            if ($now !== $live) {
                throw new ChangeError('stale', $this->label($item).' на сайте с тех пор изменили ещё раз. Прочитайте отличия заново через cms_change_set_diff');
            }
            $item->base_state = $now;
            $this->save($item);

            return true;
        });
    }

    // ---------- черновики ----------

    /**
     * @param callable(): array{0: CmsSiteView, 1: CmsSiteViewVersion} $draft создаёт редакцию уже под замком набора: отказ набора не оставит лишней
     * @return array{set: CmsSiteChangeSet, item: CmsSiteChangeSetItem}
     */
    public function putView(int $setId, callable $draft): array
    {
        $this->access->assert('cms.view.write', 'шаблон или фрагмент');
        $item = null;
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($draft, &$item) {
            [$view, $version] = $draft();
            if ((int) $view->cms_site_id !== $this->siteId || (int) $version->cms_site_view_id !== (int) $view->id) {
                throw new ChangeError('gone', 'Шаблон или редакция принадлежит другому сайту');
            }
            $item = $this->itemOf($set, 'view', ViewKind::TYPE, (int) $view->id, '');
            if (!$item->isNewRecord && (int) $item->draft_id === (int) $version->id) {
                return false;
            }
            if ($item->isNewRecord) {
                $item->base_state = $this->kind($item)->state($item);
            }
            $item->draft_id = $version->id;
            $item->client = $this->client;
            $this->save($item);

            return true;
        });

        return ['set' => $set, 'item' => $item];
    }

    /**
     * Кусок текста: old => new. Ищется в черновике, если он есть, иначе в тексте сайта.
     *
     * @param string|null $revision состояние, которое читал вызывающий: сайта или черновика
     * @return array{set: CmsSiteChangeSet, item: CmsSiteChangeSetItem, repeated: bool}
     */
    public function patch(int $setId, string $type, int $id, string $field, array $edits, ?string $revision): array
    {
        $this->access->assert(TextKind::rightOf($type, 'write'), "$type #$id");
        $record = $this->texts()->record($type, $id, $field);
        $request = md5(serialize([$type, $id, $field, $edits, $revision]));
        $repeated = false;
        $item = null;
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($type, $id, $field, $edits, $revision, $record, $request, &$item, &$repeated) {
            $item = $this->itemOf($set, 'text', $type, $id, $field);
            if (!$item->isNewRecord && $item->request_hash === $request) {
                $repeated = true;

                return false;
            }
            $live = $this->revisions->state($record)[$field]['revision'];
            $now = $item->isNewRecord ? $live : self::draftRevision($item);
            if ($revision !== null && $revision !== $now) {
                throw new ChangeError('stale', $item->isNewRecord
                    ? 'Текст на сайте изменился после того, как вы его прочитали. Ничего не изменено: прочитайте его заново'
                    : 'В наборе уже есть черновик этого текста, и он не такой, какой вы читали. Ничего не изменено: возьмите текст и revision из cms_change_set_diff с item='.$item->id);
            }
            $text = $item->isNewRecord ? $this->revisions->shown($record, $field) : (string) $item->content;
            $value = TextPatch::apply($text, $edits);
            TextKind::assertValue($type, $field, $value);
            $this->assertSize($value);
            $this->assertNoNewScript($item, $text, $value);
            $this->putText($item, $value, $live, $request);

            return true;
        });

        return ['set' => $set, 'item' => $item, 'repeated' => $repeated];
    }

    /**
     * Тексты целиком, все или ни одного.
     *
     * @param array<string, string|null> $values поле => текст; null — у темы убрать своё значение
     * @param int|null $state состояние набора; нужно, когда черновик такого текста уже есть
     * @return array{set: CmsSiteChangeSet, items: list<CmsSiteChangeSetItem>}
     */
    public function put(int $setId, string $type, int $id, array $values, ?int $state): array
    {
        $this->access->assert(TextKind::rightOf($type, 'write'), "$type #$id");
        if (!$values) {
            throw new ChangeError('nothing', 'Не передано ни одного текста');
        }
        $records = [];
        foreach ($values as $field => $value) {
            $records[$field] = $this->texts()->record($type, $id, (string) $field);
            if ($value !== null && !is_string($value)) {
                throw new ChangeError('no_field', "$field — строка");
            }
            TextKind::assertValue($type, (string) $field, $value);
        }
        $items = [];
        $set = $this->change($setId, null, function (CmsSiteChangeSet $set) use ($type, $id, $values, $state, $records, &$items) {
            $changed = false;
            foreach ($values as $field => $value) {
                $items[] = $item = $this->itemOf($set, 'text', $type, $id, (string) $field);
                $value = $value === null && $type !== Revisions::THEME ? '' : $value;
                if (!$item->isNewRecord && $item->content === $value) {
                    continue;
                }
                if (!$item->isNewRecord && $state !== (int) $set->draft_state) {
                    throw new ChangeError('stale', "В наборе уже есть черновик $field, а change_set_state ".($state === null ? 'не передан' : 'старый').'. Ничего не изменено: посмотрите черновик через cms_change_set_diff с item='.$item->id.' и передайте change_set_state='.$set->draft_state);
                }
                $this->assertSize($value);
                $this->assertNoNewScript($item, $item->isNewRecord ? $this->revisions->shown($records[$field], $field) : $item->content, $value);
                $this->putText($item, $value, $this->revisions->state($records[$field])[$field]['revision'], '');
                $changed = true;
            }

            return $changed;
        });

        return ['set' => $set, 'items' => $items];
    }

    /** Черновик сравнивается с тем, что правят: скрипт, который уже стоял, правке рядом не мешает. */
    private function assertNoNewScript(CmsSiteChangeSetItem $item, ?string $before, ?string $after): void
    {
        if ($added = Executable::added($before, $after, $item->field)) {
            // Кусок бывает из чужого текста рядом с правкой: он виден тому, кто вправе его читать.
            $this->access->assert(self::SCRIPT, 'в тексте появляется или меняется то, что выполняет код'.($this->canRead($item) ? ': '.mb_substr(mb_scrub($added[0]), 0, 120) : ''));
        }
    }

    /** До разбора: слишком большой текст незачем и читать. */
    private function assertSize(?string $text): void
    {
        if (strlen((string) $text) > $this->revisions->maxTextBytes) {
            throw new ChangeError('too_long', 'Текст больше '.intdiv($this->revisions->maxTextBytes, 1024).' КБ');
        }
    }

    /** @param CmsSiteChangeSetItem[] $items */
    private function assertScripts(array $items, bool $return): void
    {
        if ($this->access->has(self::SCRIPT)) {
            return;
        }
        foreach ($items as $item) {
            if ($this->kind($item)->addedScripts($item, $return)) {
                $this->access->assert(self::SCRIPT, ($return ? 'возврат снова поставит на сайт' : 'набор добавляет или меняет').' скрипт: '.$this->label($item));
            }
        }
    }

    /** Есть ли в наборе скрипт, которого на сайте нет: такой просмотр идёт в песочнице. */
    public function hasNewScripts(CmsSiteChangeSet $set): bool
    {
        foreach ($set->items as $item) {
            if ($this->kind($item)->addedScripts($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Скрипты, которые на странице не появятся, и шрифты, которых тема не подключает. Без этого автор не узнает, почему их нет.
     *
     * @return list<string>
     */
    public function assetWarnings(CmsSiteChangeSet $set): array
    {
        $after = $this->blocks->withDrafts($this->drafts($set));
        $views = $after->views($this->siteId);
        $result = [];
        $shared = isset($after->shared()['js']) ? $views->scripts([SharedAssets::CODES['js']]) : [];
        $pages = [];
        foreach ($set->items as $item) {
            if ($item->kind === 'text' && in_array($item->object_type, [Revisions::TREE, Revisions::ELEMENT], true)) {
                $pages[$this->label($item)] = [array_filter(array_map(fn ($tag) => $tag->attributes['view'] ?? null, SiteBlocks::tagsOf((string) $item->content))), (string) $item->content];
            } elseif ($item->kind === 'view') {
                $code = CmsSiteView::find()->select('code')->andWhere(['id' => $item->object_id])->scalar();
                $pages[$this->label($item)] = [[$code], ''];
            }
        }
        $output = $after->scriptOutput();
        foreach ($pages as $name => [$codes, $html]) {
            $text = PageScript::compose($shared + $views->scripts(array_values($codes)));
            if ($text === '') {
                continue;
            }
            $problem = $output ? SiteBlocks::overLimit($output, strlen($text), $html) : 'в настройке scriptOutput сайта указан неверный класс';
            $problem and $result[] = "$name: скрипты на странице не появятся — $problem";
        }
        foreach ($set->items as $item) {
            if ($item->object_type === Revisions::THEME && in_array($item->field, ['font_headers', 'font_texts'], true) && (string) $item->content !== '') {
                $theme = \skeeks\cms\models\CmsTheme::findOne($item->object_id)?->objectTheme;
                $theme && !Palette::isFontLoaded((string) $item->content, $theme) and $result[] = $this->label($item).": шрифт «{$item->content}» тема не подключает (font_css), у посетителя будет запасной";
            }
        }

        return $result;
    }

    private function putText(CmsSiteChangeSetItem $item, ?string $text, string $live, string $request): void
    {
        if ($text !== null && !mb_check_encoding($text, 'UTF-8')) {
            throw new ChangeError('encoding', 'Текст не в UTF-8');
        }
        if ($item->isNewRecord) {
            $item->base_state = $live;
        }
        $item->content = $text;
        $item->request_hash = $request;
        $item->client = $this->client;
        $this->save($item);
    }

    /** Состояние черновика текста: передаётся как revision со следующей правкой куска. */
    public static function draftRevision(CmsSiteChangeSetItem $item): string
    {
        return 'draft-'.($item->content === null ? 'none' : substr(hash('sha256', $item->content), 0, 16));
    }

    // ---------- проверка ----------

    /** @return array<int, int> номер шаблона => редакция из набора */
    public function drafts(CmsSiteChangeSet $set): array
    {
        $drafts = [];
        foreach ($set->items as $item) {
            $item->kind === 'view' and $drafts[(int) $item->object_id] = (int) $item->draft_id;
        }

        return $drafts;
    }

    /** @return list<array{item: int, title: string, author: string}> что на сайте изменили с начала черновика */
    public function conflicts(CmsSiteChangeSet $set): array
    {
        $result = [];
        foreach ($set->items as $item) {
            $kind = $this->kind($item);
            try {
                if (!$kind->isBase($item) && !$kind->isDraft($item)) {
                    $result[] = ['item' => (int) $item->id, 'title' => $this->label($item), 'author' => $this->canRead($item) ? $kind->author($item) : 'изменён на сайте'];
                }
            } catch (ChangeError $error) {
                $result[] = ['item' => (int) $item->id, 'title' => $this->label($item), 'author' => $this->canRead($item) ? $error->getMessage() : 'на сайте его уже нет'];
            }
        }

        return $result;
    }

    /**
     * Шаблоны и фрагменты, какими они станут все вместе: порядок предметов ничего не решает.
     *
     * @param array<int, int> $drafts номер шаблона => редакция, 0 — снимается с публикации
     * @return list<array{code: string, issue: Issue}|string>
     */
    private function viewErrors(array $drafts): array
    {
        $errors = [];
        if (!$drafts) {
            return $errors;
        }
        $after = $this->blocks->withDrafts($drafts)->views($this->siteId);
        $versions = CmsSiteViewVersion::find()->andWhere(['id' => array_values(array_filter($drafts))])->indexBy('id')->all();
        foreach (CmsSiteView::find()->andWhere(['cms_site_id' => $this->siteId, 'id' => array_keys($drafts)])->all() as $view) {
            $version = $versions[$drafts[(int) $view->id]] ?? null;
            foreach ($version ? $after->check($view, $version) : [] as $issue) {
                $errors[] = ['code' => $view->code, 'issue' => $issue];
            }
        }

        return [...$errors, ...$this->blocks->views($this->siteId)->broken($drafts)];
    }

    /** @param list<array{code: string, issue: Issue}|string> $errors @return list<string> */
    private function lines(array $errors): array
    {
        if (!$this->access->has('cms.view.read')) {
            return ['ошибок: '.count($errors).', прочитать их можно с правом cms.view.read'];
        }

        return array_map(fn ($error) => is_string($error) ? $error : "«{$error['code']}» — {$error['issue']}", $errors);
    }

    /** @return array{conflicts: list<array>, errors: list<array{code: string, issue: Issue}|string>, warnings: list<string>} */
    public function validate(CmsSiteChangeSet $set): array
    {
        $this->assertRights($set->items, 'read');
        $drafts = $this->drafts($set);
        $after = $this->blocks->withDrafts($drafts);
        $warnings = [];
        foreach ($set->items as $item) {
            if ($item->kind === 'text' && in_array($item->field, ['description_short', 'description_full', 'header_custom_html', 'footer_custom_html'], true)) {
                foreach ($after->checkText((string) $item->content, $item->field) as $issue) {
                    $warnings[] = $this->kind($item)->title($item).' — '.$issue;
                }
            }
        }

        $overflow = $this->texts()->overflow($set->items);
        array_push($warnings, ...$this->assetWarnings($set));

        return ['conflicts' => $this->conflicts($set), 'errors' => [...($overflow ? [$overflow] : []), ...$this->viewErrors($drafts)], 'warnings' => $warnings];
    }

    /** Предпросмотр покажет то же, что выйдет после публикации, — если это помещается в базу. */
    public function assertFits(CmsSiteChangeSet $set): void
    {
        if ($overflow = $this->texts()->overflow($set->items)) {
            throw new ChangeError('too_long', $overflow);
        }
    }

    // ---------- публикация и возврат ----------

    /**
     * @param int $state состояние набора, которое видел тот, кто публикует
     * @return array{0: CmsSiteChangeSet, 1: bool} набор и «уже опубликован этим же вызовом»
     */
    public function publish(int $setId, int $state): array
    {
        $set = $this->find($setId);
        if ($set->status === CmsSiteChangeSet::PUBLISHED && (int) $set->draft_state === $state) {
            return [$set, true];
        }
        $this->open($set);
        if (!$set->items) {
            throw new ChangeError('empty', "В наборе «{$set->name}» ничего нет");
        }
        $this->assertRights($set->items, 'write');
        $this->assertAlive($set->items, 'Набор не опубликован. Уберите их из набора: cms_change_set_save с remove_item');
        $set = $this->together($set, $set->items, $state, function (CmsSiteChangeSet $set) {
            $this->open($set);
            $this->assertRights($set->items, 'write');
            if ($conflicts = $this->conflicts($set)) {
                throw new ChangeError('conflict', "Набор «{$set->name}» не опубликован: на сайте уже изменили то, что в нём меняется. Сайт остался прежним. Посмотрите отличия через cms_change_set_diff, затем уберите предмет из набора или подтвердите его через cms_change_set_save (accept)",
                    array_map(fn ($conflict) => "{$conflict['title']}: {$conflict['author']}", $conflicts));
            }
            if ($errors = $this->viewErrors($this->drafts($set))) {
                throw new ChangeError('invalid', "Набор «{$set->name}» не опубликован, сайт остался прежним. Ошибки в шаблонах", $this->lines($errors));
            }
            // Под теми же замками, что и состояние: сравнивается то, что на сайте в эту минуту.
            $this->assertScripts($set->items, false);
            foreach ($this->ordered($set->items) as $item) {
                $this->kind($item)->publish($item);
                $this->save($item);
            }
            $set->status = CmsSiteChangeSet::PUBLISHED;
            $set->published_at = time();
            $set->published_by = $this->userId();
        });

        return [$set, false];
    }

    /**
     * Возврат всего набора. Меняли после публикации — сначала список; продолжить можно только с тем состоянием, которое в нём показано.
     *
     * @param list<int> $except предметы, которые остаются как есть: их ручную правку сохраняют
     * @param string|null $state состояние из ответа со списком
     * @return array{set: CmsSiteChangeSet, returned: bool, later: list<array{item: int, title: string, changes: list<string>}>, warnings: list<string>, state: string}
     */
    public function revert(int $setId, array $except = [], ?string $state = null, bool $confirm = false): array
    {
        $set = $this->find($setId);
        if ($set->status === CmsSiteChangeSet::RETURNED) {
            return ['set' => $set, 'returned' => true, 'later' => [], 'warnings' => [], 'state' => ''];
        }
        if ($set->status !== CmsSiteChangeSet::PUBLISHED) {
            throw new ChangeError('not_published', "Набор «{$set->name}» не опубликован, возвращать нечего");
        }
        foreach ($except as $id) {
            $this->item($set, $id);
        }
        $this->assertRights($set->items, 'write');
        $answer = null;
        $returning = fn (CmsSiteChangeSet $set) => array_values(array_filter($set->items, fn ($item) => !in_array((int) $item->id, $except, true)));
        // Удалённое вернуть нельзя, но и остальному набору оно не мешает: его называют в except.
        $this->assertAlive($returning($set), 'Ничего не возвращено. Чтобы вернуть остальное, перечислите их в except');
        $set = $this->together($set, $returning($set), null, function (CmsSiteChangeSet $set) use ($except, $returning, $state, $confirm, &$answer) {
            if ($set->status !== CmsSiteChangeSet::PUBLISHED) {
                throw new ChangeError('stale', "Набор «{$set->name}» за это время уже вернули");
            }
            $this->assertRights($set->items, 'write');
            $items = $returning($set);
            $later = $states = $drafts = [];
            foreach ($items as $item) {
                $kind = $this->kind($item);
                $states[] = [(int) $item->id, $kind->state($item)];
                if (!$kind->isReturned($item)) {
                    $changes = $kind->later($item);
                    $changes and $later[] = ['item' => (int) $item->id, 'title' => $this->label($item), 'changes' => $this->canRead($item) ? $changes : ['изменён после публикации']];
                    $item->kind === 'view' and $drafts[(int) $item->object_id] = (int) $item->before_id;
                }
            }
            $now = substr(hash('sha256', serialize([$set->id, $except, $states])), 0, 32);
            $warnings = $this->left($drafts, $items);
            $answer = ['returned' => false, 'later' => $later, 'warnings' => $warnings, 'state' => $now];
            if (($later || $warnings) && !($confirm && $state === $now)) {
                return false;
            }
            if ($state !== null && $state !== $now) {
                throw new ChangeError('stale', 'Сайт с тех пор изменился ещё раз. Ничего не возвращено: повторите без confirm и посмотрите список заново');
            }
            if ($errors = $this->viewErrors($drafts)) {
                throw new ChangeError('invalid', "Набор «{$set->name}» не возвращён, сайт остался прежним. С прежними редакциями сломались бы шаблоны", $this->lines($errors));
            }
            $this->assertScripts($items, true);
            foreach ($this->ordered($items) as $item) {
                if (!$this->kind($item)->isReturned($item)) {
                    $this->kind($item)->revert($item);
                }
                $item->returned_at = time();
                $this->save($item);
            }
            $set->status = CmsSiteChangeSet::RETURNED;
            $set->returned_at = time();
            $set->returned_by = $this->userId();
            $answer['returned'] = true;

            return true;
        });

        return ['set' => $set] + $answer;
    }

    /**
     * Шаблоны, которых до набора не было: возврат снимет их с сайта, и блоки на страницах вне набора покажут запасной текст.
     *
     * @param array<int, int> $drafts
     * @param list<CmsSiteChangeSetItem> $items
     * @return list<string>
     */
    private function left(array $drafts, array $items): array
    {
        $gone = array_keys(array_filter($drafts, fn ($version) => $version === 0));
        $result = [];
        foreach ($gone ? CmsSiteView::find()->andWhere(['id' => $gone, 'purpose' => 'card'])->all() : [] as $view) {
            foreach ((new Usage($this->blocks, $this->siteId))->texts([$view]) as $place) {
                $inside = array_filter($items, fn ($item) => $item->kind === 'text' && [$item->object_type, (int) $item->object_id, $item->field] === [$place['object'], $place['id'], $place['field']]);
                $inside or $result[] = ($this->access->has('cms.view.read') ? "шаблон «{$view->code}»" : 'шаблон из набора (его код виден с правом cms.view.read)')." снимется с сайта, а он стоит вне набора: ".($this->access->has(TextKind::rightOf($place['object'], 'read')) ? "{$place['title']}, {$place['field']}" : 'на странице, читать которую у вас нет права');
            }
        }

        return $result;
    }

    /**
     * Общая транзакция: замки всех текстов, строка набора, строки шаблонов — и только потом чтение.
     *
     * @param CmsSiteChangeSetItem[] $items предметы, которые меняются: только их замки и берутся
     * @param callable(CmsSiteChangeSet): mixed $change false — ничего не изменено
     */
    private function together(CmsSiteChangeSet $set, array $items, ?int $state, callable $change): CmsSiteChangeSet
    {
        $records = [];
        foreach ($items as $item) {
            array_push($records, ...$this->kind($item)->records($item));
        }
        $seen = (int) $set->draft_state;
        $changed = false;
        $set = $this->revisions->together($records, function () use ($set, $state, $seen, $change, &$changed) {
            $set = $this->locked((int) $set->id);
            if ($state !== null && (int) $set->draft_state !== $state || (int) $set->draft_state !== $seen) {
                throw $this->stale($set);
            }
            $this->blocks->views($this->siteId)->lock();
            $changed = $change($set) !== false;
            $changed and $this->save($set);

            return $set;
        });
        if ($changed) {
            // Кеш сайта — после завершения: до него другие ещё читали прежнее.
            $this->blocks->views($this->siteId)->forget();
            \Yii::$app->skeeks->site && TagDependency::invalidate(\Yii::$app->cache, \Yii::$app->skeeks->site->cacheTag);
        }

        return $set;
    }

    /** Порядок записи не зависит от порядка добавления. @param CmsSiteChangeSetItem[] $items @return CmsSiteChangeSetItem[] */
    private function ordered(array $items): array
    {
        usort($items, fn ($a, $b) => [$a->kind, $a->object_type, (int) $a->object_id, $a->field] <=> [$b->kind, $b->object_type, (int) $b->object_id, $b->field]);

        return $items;
    }

    // ---------- внутреннее ----------

    /** Правка набора под замком его строки. @param callable(CmsSiteChangeSet): bool $change меняется ли что-нибудь */
    private function change(int $setId, ?int $state, callable $change): CmsSiteChangeSet
    {
        try {
            return $this->db->transaction(function () use ($setId, $state, $change) {
                $set = $this->locked($setId);
                $this->open($set);
                if ($state !== null && (int) $set->draft_state !== $state) {
                    throw $this->stale($set);
                }
                if ($change($set)) {
                    $set->draft_state = (int) $set->draft_state + 1;
                    $this->save($set);
                }

                return $set;
            });
        } catch (\yii\db\Exception $error) {
            throw in_array((int) ($error->errorInfo[1] ?? 0), [1062, 1205, 1213], true) ? new ChangeError('busy', 'Набор сейчас меняют. Ничего не изменено, повторите через несколько секунд') : $error;
        }
    }

    private function locked(int $setId): CmsSiteChangeSet
    {
        return CmsSiteChangeSet::findBySql('SELECT * FROM '.CmsSiteChangeSet::tableName().' WHERE [[id]] = :id AND [[cms_site_id]] = :site FOR UPDATE', [':id' => $setId, ':site' => $this->siteId])->one()
            ?? throw new ChangeError('no_set', "Набора #$setId на этом сайте нет");
    }

    private function open(CmsSiteChangeSet $set): void
    {
        if ($set->status !== CmsSiteChangeSet::OPEN) {
            throw new ChangeError('not_open', "Набор «{$set->name}» ".CmsSiteChangeSet::STATUSES[$set->status].', менять его нельзя. Создайте новый: cms_change_set_save с name');
        }
    }

    private function stale(CmsSiteChangeSet $set): ChangeError
    {
        $last = CmsSiteChangeSetItem::find()->andWhere(['cms_site_change_set_id' => $set->id])->orderBy(['updated_at' => SORT_DESC, 'id' => SORT_DESC])->limit(1)->one();

        return new ChangeError('stale', "Набор «{$set->name}» изменили после того, как вы его прочитали".($last ? ': '.$this->label($last).($last->client !== '' && $this->canRead($last) ? ", {$last->client}" : '') : '')
            .". Ничего не изменено. Прочитайте его через cms_change_set_diff, сейчас состояние {$set->draft_state}");
    }

    private function item(CmsSiteChangeSet $set, int $id): CmsSiteChangeSetItem
    {
        foreach ($set->items as $item) {
            if ((int) $item->id === $id) {
                return $item;
            }
        }
        throw new ChangeError('no_item', "Предмета #$id в наборе «{$set->name}» нет");
    }

    private function itemOf(CmsSiteChangeSet $set, string $kind, string $type, int $id, string $field): CmsSiteChangeSetItem
    {
        $key = ['cms_site_change_set_id' => $set->id, 'kind' => $kind, 'object_type' => $type, 'object_id' => $id, 'field' => $field];
        $item = CmsSiteChangeSetItem::find()->andWhere($key)->one();
        if (!$item && CmsSiteChangeSetItem::find()->andWhere(['cms_site_change_set_id' => $set->id])->count() >= self::MAX_ITEMS) {
            throw new ChangeError('limit', 'В наборе не больше '.self::MAX_ITEMS.' предметов');
        }

        return $item ?? new CmsSiteChangeSetItem($key);
    }

    /** @param CmsSiteChangeSetItem[] $items */
    public function assertRights(array $items, string $action): void
    {
        foreach ($items as $item) {
            $this->assertRight($item, $action);
        }
    }

    public function assertRight(CmsSiteChangeSetItem $item, string $action): void
    {
        $this->access->assert($this->kind($item)->right($item, $action), "оно нужно предмету набора #{$item->id}");
    }

    /** Название предмета тому, кто вправе его читать; остальным — только его номер в наборе. */
    private function label(CmsSiteChangeSetItem $item): string
    {
        return $this->canRead($item) ? $this->kind($item)->title($item) : "предмет #{$item->id} (чтобы его назвать, нужно право ".$this->kind($item)->right($item, 'read').')';
    }

    /** @param CmsSiteChangeSetItem[] $items */
    private function assertAlive(array $items, string $advice): void
    {
        $gone = [];
        foreach ($items as $item) {
            try {
                $this->kind($item)->state($item);
            } catch (ChangeError $error) {
                if ($error->reason !== 'gone') {
                    throw $error;
                }
                $gone[] = "item {$item->id}: ".$this->label($item);
            }
        }
        if ($gone) {
            throw new ChangeError('gone', "Этого на сайте уже нет. $advice", $gone);
        }
    }

    public function canRead(CmsSiteChangeSetItem $item): bool
    {
        return $this->access->has($this->kind($item)->right($item, 'read'));
    }

    private function userId(): ?int
    {
        return \Yii::$app->has('user') && !\Yii::$app->user->isGuest ? (int) \Yii::$app->user->id : null;
    }

    private function save(\yii\db\ActiveRecord $record): void
    {
        if (!$record->save()) {
            throw new ChangeError('not_valid', implode(' ', $record->getFirstErrors()));
        }
    }

    /**
     * Редакции истории, к которым набор ещё может вернуть сайт: пределы истории их не трогают (Revisions::$keepers).
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public static function keep(array $ids): array
    {
        $rows = (new Query)->select(['i.before_id', 'i.after_id'])->from(['i' => CmsSiteChangeSetItem::tableName()])->innerJoin(['s' => CmsSiteChangeSet::tableName()], 's.id = i.cms_site_change_set_id')
            ->andWhere(['s.status' => CmsSiteChangeSet::PUBLISHED, 'i.kind' => 'text'])->andWhere(['or', ['i.before_id' => $ids], ['i.after_id' => $ids]])->all(CmsSiteChangeSet::getDb());

        return array_values(array_unique(array_map('intval', array_filter(array_merge(array_column($rows, 'before_id'), array_column($rows, 'after_id'))))));
    }
}
