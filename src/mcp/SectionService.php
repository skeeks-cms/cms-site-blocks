<?php
namespace skeeks\siteblocks\mcp;

use skeeks\cms\models\CmsTree;
use skeeks\cms\revision\TextPatch;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionOrder;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\Pcre;
use skeeks\siteblocks\Period;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\SectionStore;
use yii\base\UserException;

/** Инструменты cms_section_*: параметры, права и ответы. Правила — section\SectionStore и changes\ChangeSets. */
final class SectionService extends Service
{
    private const TURN_ON = 'Показывает секции вид страницы site-sections: cms_tree_update с attributes {"view_file": "site-sections"}, с тем же change_set_id — вместе с набором.';

    /** Имя в API => поле. */
    private const FIELDS = ['name' => 'name', 'question' => 'question', 'is_shown' => 'is_shown', 'from' => 'show_from', 'until' => 'show_until', 'html' => 'html', 'css' => 'css', 'js' => 'js'];

    private function store(): SectionStore
    {
        return $this->blocks()->sections($this->site(), $this->client(), $this->access());
    }

    private function tree(array $arguments): CmsTree
    {
        $this->site($arguments);

        return $this->store()->tree($this->number($arguments, 'tree_id', true));
    }

    /** Страница, какой её видно в этом наборе, или на сайте. @return array{0: PageState, 1: string, 2: \skeeks\siteblocks\models\CmsSiteChangeSet|null} */
    private function pageOf(CmsTree $tree, array $arguments): array
    {
        $setId = $this->number($arguments, 'change_set_id');
        if ($setId === null) {
            return [PageState::of((int) $tree->id), (string) $tree->view_file, null];
        }
        $set = $this->sets()->find($setId);
        $page = $this->sets()->inSet($set, (int) $tree->id);

        return [$page->state, $page->view, $set];
    }

    public function list(array $arguments): array
    {
        $this->only($arguments, ['tree_id', 'change_set_id', 'cms_site_id']);
        $tree = $this->tree($arguments);
        [$state, $view, $set] = $this->pageOf($tree, $arguments);
        $texts = [];
        foreach ($state->ids() as $id) {
            $texts[$id] = $this->store()->version($this->store()->find($id), $state->sections[$id]['version_id']);
        }

        return ['tree_id' => (int) $tree->id, 'tree_name' => (string) $tree->name, 'view_file' => $view, 'page_mode' => $view === PageState::VIEW ? 'sections' : 'text',
            'order_revision' => $set ? $this->sets()->orderNow($set, (int) $tree->id) : $state->orderState(),
            'items' => array_map(fn ($id) => $this->brief($state, $id, $texts[$id], $set), $state->ids()), 'warnings' => $this->store()->warnings($state)]
            + ($set ? ['change_set' => ChangeSetService::brief($set)] : [])
            + ($view === PageState::VIEW ? [] : ['message' => $state->sections ? 'Секции опубликованы, но страница показывает прежний текст: вид site-sections не включён. '.self::TURN_ON : 'Страница показывает текст раздела, секций у неё нет. Разделить текст на секции — cms_section_split, собрать новую страницу — cms_section_save. '.self::TURN_ON]);
    }

    /** Коротко о секции: для списка и для cms_tree_get. */
    private function brief(PageState $state, int $id, CmsSiteSectionVersion $version, ?\skeeks\siteblocks\models\CmsSiteChangeSet $set): array
    {
        $section = $state->sections[$id];
        if (!$this->access()->has('cms.tree.read')) { // правил или возвращал вслепую: название и вопрос — уже содержание
            return ['id' => $id, 'code' => $section['code']];
        }
        $isDraft = $set && $section['version_id'] !== $section['current_id'];

        return ['id' => $id, 'code' => $section['code'], 'anchor' => $state->anchor($id), 'name' => (string) $section['name'], 'question' => $section['question'], 'is_shown' => $section['is_shown'], 'from' => $section['show_from'], 'until' => $section['show_until'],
            'status' => $isDraft ? 'draft' : PageState::status($section, Period::now()), 'revision' => $set ? $this->sets()->sectionNow($set, $this->store()->find($id))[1] : SectionStore::revision($version), 'size' => $section['size'],
            'has_css' => $section['has_css'], 'has_js' => $section['has_js'], 'has_scripts' => (bool) $section['facts']['scripts']];
    }

    /** @return array{0: CmsSiteSection, 1: PageState, 2: \skeeks\siteblocks\models\CmsSiteChangeSet|null} */
    private function section(array $arguments): array
    {
        $store = $this->store();
        if (($id = $this->number($arguments, 'id')) !== null) {
            $section = $store->find($id);
            $treeId = $this->number($arguments, 'tree_id');
            if ($treeId !== null && $treeId !== (int) $section->cms_tree_id) {
                throw new UserException("Секция #$id стоит не в разделе #$treeId. Ничего не изменено");
            }
            $tree = $store->tree((int) $section->cms_tree_id);
        } else {
            $tree = $store->tree($this->number($arguments, 'tree_id', true));
            $code = $this->text($arguments, 'code', true);
            $section = $store->byCode((int) $tree->id, $code) ?? throw $store->unknown($code);
        }
        [$state, , $set] = $this->pageOf($tree, $arguments);
        // Черновик, которого на сайте не было, вне своего набора не существует.
        isset($state->sections[(int) $section->id]) or throw $store->unknown($section->code);

        return [$section, $state, $set];
    }

    public function get(array $arguments): array
    {
        $this->only($arguments, ['tree_id', 'code', 'id', 'version', 'part', 'text_offset', 'change_set_id', 'cms_site_id']);
        $this->site($arguments);
        [$section, $state, $set] = $this->section($arguments);
        $id = (int) $section->id;
        $number = $this->number($arguments, 'version');
        $version = $number === null ? $this->store()->version($section, $state->sections[$id]['version_id']) : $this->published($section, $number);
        $only = $this->text($arguments, 'part');
        if ($only !== null && !in_array($only, CmsSiteSectionVersion::PARTS, true)) {
            throw new UserException('part: '.implode(', ', CmsSiteSectionVersion::PARTS));
        }
        $offset = $this->number($arguments, 'text_offset') ?? 0;
        if ($offset && $only === null) {
            throw new UserException('text_offset — вместе с part');
        }
        $parts = [];
        $room = self::MAX_TEXT;
        foreach ($only === null ? CmsSiteSectionVersion::PARTS : [$only] as $part) {
            $parts[$part] = self::slice((string) $version->$part, $offset, $room);
            $room -= strlen($parts[$part]['text']);
        }
        $content = $version->content();

        return ['tree_id' => (int) $section->cms_tree_id] + ($number === null ? $this->brief($state, $id, $version, $set) : ['id' => $id, 'code' => $section->code, 'name' => $content['name'], 'question' => $content['question'], 'is_shown' => (bool) $content['is_shown'], 'from' => $content['show_from'], 'until' => $content['show_until'],
            'message' => 'Это прежняя редакция. Чтобы править секцию, прочитайте нынешнюю: без version']) + ['version' => (int) $version->version, 'created_at' => (int) $version->created_at, 'created_by' => self::person($version->created_by), 'client' => (string) $version->client, 'note' => (string) $version->note] + $parts;
    }

    /** Редакция, которая была на сайте. Черновик чужого набора историей секции не считается. */
    private function published(CmsSiteSection $section, int $number): CmsSiteSectionVersion
    {
        return $section->getVersions()->andWhere(['version' => $number])->one() ?? throw new UserException("У секции «{$section->code}» нет редакции $number");
    }

    /** @return array<string, mixed> */
    private function fields(array $arguments): array
    {
        $fields = [];
        foreach (self::FIELDS as $name => $field) {
            if (!array_key_exists($name, $arguments)) {
                continue;
            }
            $value = $arguments[$name];
            if ($name === 'is_shown' ? !is_bool($value) : $value !== null && !is_string($value)) {
                throw new UserException($name === 'is_shown' ? 'is_shown — true или false' : "$name — строка");
            }
            $fields[$field] = $value;
        }

        return $fields;
    }

    public function save(array $arguments): array
    {
        $this->only($arguments, ['tree_id', 'code', 'revision', ...array_keys(self::FIELDS), 'copy_from', 'note', 'change_set_id', 'cms_site_id']);
        $this->assertUser();
        $tree = $this->tree($arguments);
        $fields = $this->fields($arguments);
        $revision = $this->text($arguments, 'revision');
        if ($revision !== null && $this->text($arguments, 'code') === null) {
            throw new UserException('Для правки нужны code и revision секции');
        }

        return $this->change((int) $tree->id, $this->text($arguments, 'code'), $fields, $revision, $this->text($arguments, 'copy_from'), $arguments);
    }

    /** @param array<string, mixed>|callable(array): array<string, mixed> $fields */
    private function change(int $treeId, ?string $code, array|callable $fields, ?string $revision, ?string $copyFrom, array $arguments): array
    {
        $note = mb_substr((string) $this->text($arguments, 'note'), 0, 500);
        $setId = $this->number($arguments, 'change_set_id');
        if ($setId !== null) {
            $sets = $this->sets();
            $result = $sets->putSection($setId, $treeId, $code, $fields, $revision, $copyFrom, $note);
            [$section, $version, $same] = [$result['section'], $result['version'], $result['same']];
            $state = $sets->inSet($result['set'], $treeId)->state;
            $data = ['state' => 'draft', 'changed' => !$same, 'change_set' => ChangeSetService::brief($result['set'])] + ($result['item'] ? ['item' => (int) $result['item']->id] : []);
            $brief = $this->brief($state, (int) $section->id, $version, $result['set']);
            $message = $same ? 'Ничего не изменилось: в наборе уже то же самое.' : 'Изменён черновик набора, сайт прежний. Посмотреть — cms_change_set_preview, опубликовать — cms_change_set_publish.'
                .($sets->inSet($result['set'], $treeId)->view === PageState::VIEW ? '' : ' Секций на странице пока не будет видно: '.self::TURN_ON);
        } else {
            [$section, $version, $same, $was] = $this->store()->publish($treeId, $code, $fields, $revision, $copyFrom, $note, $this->access());
            $state = PageState::of($treeId);
            $data = ['state' => 'published', 'changed' => !$same] + ($was === '' ? [] : ['previous_version' => (int) $was]);
            $brief = $this->brief($state, (int) $section->id, $version, null);
            $message = $same ? 'На сайте уже то же самое, ничего не изменилось.' : (PageState::isPage($this->store()->tree($treeId)) ? 'На сайте видно сразу.' : 'Секция сохранена, но страница показывает прежний текст: включите вид через cms_tree_update с view_file=site-sections.')
                .($was === '' || $same ? '' : ' Прежняя редакция — '.(int) $was.', вернуть её можно через cms_revision_restore.');
        }

        return $data + ['tree_id' => $treeId] + $brief + ['version' => (int) $version->version, 'warnings' => $this->store()->warnings($state, null, [(int) $section->id]), 'message' => $message];
    }

    public function order(array $arguments): array
    {
        $this->only($arguments, ['tree_id', 'codes', 'order_revision', 'change_set_id', 'cms_site_id']);
        $this->assertUser();
        $tree = $this->tree($arguments);
        $codes = $arguments['codes'] ?? null;
        if (!is_array($codes) || !array_is_list($codes) || array_filter($codes, fn ($code) => !is_string($code))) {
            throw new UserException('codes — список кодов всех секций страницы в новом порядке');
        }
        $revision = $this->text($arguments, 'order_revision', true);
        $setId = $this->number($arguments, 'change_set_id');
        if ($setId !== null) {
            $set = $this->sets()->putOrder($setId, (int) $tree->id, $codes, $revision)['set'];

            return ['state' => 'draft', 'tree_id' => (int) $tree->id, 'codes' => $this->sets()->inSet($set, (int) $tree->id)->state->codes(), 'order_revision' => $this->sets()->orderNow($set, (int) $tree->id), 'change_set' => ChangeSetService::brief($set), 'message' => 'Порядок — в черновике набора, сайт прежний.'];
        }
        $changed = $this->store()->reorder((int) $tree->id, $codes, $revision, $this->access());
        $state = PageState::of((int) $tree->id);

        return ['state' => 'published', 'changed' => $changed, 'tree_id' => (int) $tree->id, 'codes' => $state->codes(), 'order_revision' => $state->orderState(), 'message' => $changed ? 'Секции переставлены, на сайте видно сразу. Прежний порядок — в cms_revision_list с object=cms_site_section_order.' : 'Секции уже стоят в этом порядке.'];
    }

    public function split(array $arguments): array
    {
        $this->only($arguments, ['tree_id', 'by', 'sections', 'change_set_id', 'split_state', 'confirm', 'cms_site_id']);
        $tree = $this->tree($arguments);
        $this->access()->assert('cms.tree.read', 'деление показывает текст страницы');
        SectionStore::assertEnabled();
        $by = $this->text($arguments, 'by') ?? 'auto';
        if (!in_array($by, ['auto', 'parts', 'tags'], true)) {
            throw new UserException('by: auto, parts — по элементам с data-part, tags — по внешним элементам');
        }
        $names = $arguments['sections'] ?? [];
        if (!is_array($names) || !array_is_list($names)) {
            throw new UserException('sections — список по порядку секций: [{"code": "hero", "name": "Первый экран"}]');
        }
        foreach ($names as $name) {
            if (!is_array($name) || array_diff(array_keys($name), ['code', 'name', 'question']) || array_filter($name, fn ($value) => !is_string($value))) {
                throw new UserException('В sections у каждой секции — только code, name и question, строками');
            }
        }
        if (($arguments['confirm'] ?? false) === true) {
            $this->assertUser();
            $setId = $this->number($arguments, 'change_set_id') ?? throw new UserException('Деление сохраняется только в набор изменений: передайте change_set_id. Ничего не изменено');
            $result = $this->sets()->split($setId, (int) $tree->id, $by, $names, $this->text($arguments, 'split_state', true));

            return ['state' => 'draft', 'tree_id' => (int) $tree->id, 'codes' => array_column($result['split']->pieces, 'code'), 'change_set' => ChangeSetService::brief($result['set']),
                'message' => 'Секции, их порядок и вид страницы — в наборе, сайт прежний, текст раздела не изменён. Посмотреть — cms_change_set_preview, опубликовать — cms_change_set_publish.'];
        }
        $this->store()->assertSplittable($tree);
        $split = $this->blocks()->split((string) $tree->description_full, $by, $names);
        if ($split->problem !== null) {
            return ['tree_id' => (int) $tree->id, 'by' => $split->by, 'sections' => [], 'problems' => [$split->problem], 'warnings' => [], 'requires_confirmation' => true, 'message' => 'Так разделить нельзя, причины в problems. Ничего не изменено.'];
        }
        $items = $problems = [];
        foreach ($split->pieces as $i => $piece) {
            try {
                if (!Pcre::match(CmsSiteSection::CODE, $piece['code'])) {
                    throw new UserException('код «'.mb_substr($piece['code'], 0, 40).'» не подходит: от 2 до 30 знаков, строчная латиница, цифры и дефис, первая — буква');
                }
                $this->store()->content($piece['code'], array_diff_key($piece, ['code' => 1, 'wrapped' => 1]));
            } catch (UserException $error) {
                $problems[] = 'Секция '.($i + 1).': '.$error->getMessage();
            }
            $items[] = ['code' => $piece['code'], 'name' => $piece['name'], 'question' => $piece['question'], 'size' => strlen($piece['html']), 'begins' => mb_substr(trim($piece['html']), 0, 120), 'is_wrapped' => $piece['wrapped']];
        }
        foreach (array_count_values(array_column($split->pieces, 'code')) as $code => $times) {
            $times > 1 and $problems[] = "Код «{$code}» повторяется. Задайте свой в sections или исправьте data-part в тексте";
        }
        $warnings = [];
        if (array_filter($split->pieces, fn ($piece) => $piece['wrapped'])) {
            $warnings[] = 'Секции с is_wrapped получат обёртку <section>: у соседних элементов появится лишний уровень, правила CSS вида «a + b» и «main > p» перестанут к ним подходить';
        }
        array_push($warnings, ...$this->store()->leaks($tree));
        $tree->view_file !== 'html-content' and $warnings[] = 'Сейчас у страницы другой вид: обвязка темы (заголовок, хлебные крошки, поля по бокам) у страницы из секций не выводится';

        return ['tree_id' => (int) $tree->id, 'by' => $split->by, 'sections' => $items, 'problems' => $problems, 'warnings' => $warnings, 'requires_confirmation' => true] + ($problems ? [] : ['split_state' => $split->state()])
            + ['message' => $problems ? 'Так разделить нельзя, причины в problems. Ничего не изменено.' : 'Ничего не изменено. Покажите деление пользователю; если он согласен, повторите с теми же параметрами, change_set_id, split_state и confirm=true.'];
    }

    // ---------- правка куска, история ----------

    /** cms_html_patch с object=cms_site_section. */
    public function patch(array $arguments): array
    {
        $this->only($arguments, ['object', 'id', 'tree_id', 'code', 'field', 'edits', 'revision', 'note', 'change_set_id', 'cms_site_id']);
        $this->assertUser();
        $this->site($arguments);
        $field = $this->text($arguments, 'field', true);
        if (!in_array($field, CmsSiteSectionVersion::PARTS, true)) {
            throw new UserException('У секции field: '.implode(', ', CmsSiteSectionVersion::PARTS));
        }
        $edits = $arguments['edits'] ?? null;
        if (!is_array($edits)) {
            throw new UserException('Нужны edits: [{"old": "что заменить", "new": "на что"}]');
        }
        [$section] = $this->section($arguments);

        return $this->change((int) $section->cms_tree_id, $section->code, fn (array $content) => [$field => TextPatch::apply((string) $content[$field], $edits)], $this->text($arguments, 'revision', true), null, $arguments) + ['object' => 'cms_site_section', 'field' => $field];
    }

    public function revisions(array $arguments): array
    {
        $this->site($arguments);
        if ($arguments['object'] === 'cms_site_section_order') {
            $this->only($arguments, ['object', 'id', 'tree_id', 'limit', 'offset', 'cms_site_id']);
            $tree = $this->store()->tree($this->number($arguments, 'tree_id') ?? $this->number($arguments, 'id', true));
            [$limit, $offset] = $this->page($arguments, 20);
            $query = CmsSiteSectionOrder::find()->andWhere(['cms_tree_id' => $tree->id]);
            $codes = CmsSiteSection::find()->select(['code', 'id'])->andWhere(['cms_tree_id' => $tree->id])->indexBy('id')->column();
            $last = (int) (clone $query)->max('id');

            return ['object' => 'cms_site_section_order', 'tree_id' => (int) $tree->id, 'order_revision' => PageState::of((int) $tree->id)->orderState(), 'total' => (int) (clone $query)->count(), 'limit' => $limit, 'offset' => $offset,
                'items' => array_map(fn ($order) => ['number' => (int) $order->id, 'is_latest' => (int) $order->id === $last, 'created_at' => (int) $order->created_at, 'created_by' => self::person($order->created_by), 'client' => (string) $order->client, 'codes' => array_values(array_filter(array_map(fn ($id) => $codes[$id] ?? null, $order->ids())))],
                    $query->orderBy(['id' => SORT_DESC])->limit($limit)->offset($offset)->all())];
        }
        $this->only($arguments, ['object', 'id', 'tree_id', 'code', 'number', 'limit', 'offset', 'cms_site_id']);
        [$section] = $this->section(array_diff_key($arguments, ['change_set_id' => 1]));
        if (($number = $this->number($arguments, 'number')) !== null) {
            return $this->get(['id' => (int) $section->id, 'version' => $number]);
        }
        [$limit, $offset] = $this->page($arguments, 20);
        $query = CmsSiteSectionVersion::find()->andWhere(['cms_site_section_id' => $section->id]);

        return ['object' => 'cms_site_section', 'id' => (int) $section->id, 'tree_id' => (int) $section->cms_tree_id, 'code' => $section->code, 'revision' => SectionStore::revision($section->currentVersion), 'total' => (int) (clone $query)->count(), 'limit' => $limit, 'offset' => $offset,
            'items' => array_map(fn ($version) => ['number' => (int) $version->version, 'is_published' => (int) $version->id === (int) $section->current_version_id, 'created_at' => (int) $version->created_at, 'created_by' => self::person($version->created_by), 'client' => (string) $version->client, 'note' => (string) $version->note, 'name' => (string) $version->name, 'is_shown' => (bool) $version->is_shown],
                $query->select(['id', 'version', 'created_at', 'created_by', 'client', 'note', 'name', 'is_shown'])->orderBy(['version' => SORT_DESC])->limit($limit)->offset($offset)->all()),
            'message' => 'Здесь и черновики наборов, которые на сайт не выходили. Текст редакции — с number.'];
    }

    public function restore(array $arguments): array
    {
        $this->assertUser();
        $this->site($arguments);
        $number = $this->number($arguments, 'number', true);
        $revision = $this->text($arguments, 'revision');
        if ($arguments['object'] === 'cms_site_section_order') {
            $this->only($arguments, ['object', 'id', 'tree_id', 'number', 'revision', 'confirm', 'cms_site_id']);
            $tree = $this->store()->tree($this->number($arguments, 'tree_id') ?? $this->number($arguments, 'id', true));
            $order = CmsSiteSectionOrder::findOne(['id' => $number, 'cms_tree_id' => $tree->id]) ?? throw new UserException("Порядка $number в истории этой страницы нет");
            $state = PageState::of((int) $tree->id);
            // Секции, о которых прежний порядок не знает, остаются на странице — в конце.
            $ids = array_values(array_unique([...array_intersect($order->ids(), $state->ids()), ...$state->ids()]));

            return $this->order(['tree_id' => (int) $tree->id, 'codes' => array_map(fn ($id) => $state->sections[$id]['code'], $ids), 'order_revision' => $revision ?? throw new UserException('Нужен revision — order_revision из cms_section_list')]);
        }
        $this->only($arguments, ['object', 'id', 'tree_id', 'code', 'number', 'revision', 'confirm', 'cms_site_id']);
        [$section, $state] = $this->section($arguments);
        $later = [];
        [$section, $changed] = $this->store()->restore((int) $section->id, $number, $revision, ($arguments['confirm'] ?? false) === true, $this->access(), $later);
        $data = ['state' => 'published', 'changed' => $changed, 'object' => 'cms_site_section', 'tree_id' => (int) $section->cms_tree_id] + $this->brief($state = PageState::of((int) $section->cms_tree_id), (int) $section->id, $section->getCurrentVersion()->one(), null);
        if ($later) {
            return $data + ['requires_confirmation' => true, 'later_changes' => array_map(fn ($version) => ['number' => (int) $version->version, 'created_at' => (int) $version->created_at, 'created_by' => self::person($version->created_by), 'client' => (string) $version->client, 'note' => (string) $version->note], $later),
                'message' => 'После этой редакции секцию меняли другие. Ничего не изменено. Покажите later_changes пользователю; если он согласен, повторите с confirm=true и revision из этого ответа.'];
        }

        return $data + ['message' => $changed ? "На сайте снова редакция $number. Та, что была до возврата, осталась в истории." : 'Эта редакция уже на сайте.'];
    }

    /** Что cms_tree_get говорит о странице из секций. */
    public function about(CmsTree $tree): array
    {
        if (!PageState::isPage($tree)) {
            return ['page_mode' => 'text'];
        }
        $state = PageState::of((int) $tree->id);
        $sections = [];
        foreach ($state->ids() as $id) {
            $brief = $this->brief($state, $id, $this->store()->version($this->store()->find($id), $state->sections[$id]['version_id']), null);
            $sections[] = array_intersect_key($brief, ['code' => 1, 'anchor' => 1, 'name' => 1, 'question' => 1, 'status' => 1, 'revision' => 1]);
        }

        return ['page_mode' => 'sections', 'sections' => $sections, 'page_note' => 'Страница собрана из секций. description_full — прежний текст, посетитель его не видит. Читать и править секции: cms_section_get, cms_section_save, cms_html_patch с object=cms_site_section'];
    }
}
