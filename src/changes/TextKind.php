<?php
namespace skeeks\siteblocks\changes;

use skeeks\cms\models\CmsSiteRevision;
use skeeks\cms\models\CmsTheme;
use skeeks\cms\revision\Revisions;
use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\preview\Drafts;
use skeeks\siteblocks\section\PageView;
use skeeks\siteblocks\security\Executable;
use skeeks\siteblocks\SiteBlocks;
use skeeks\siteblocks\source\CurrentPage;
use skeeks\siteblocks\theme\Palette;
use skeeks\siteblocks\template\Issue;
use yii\db\ActiveRecord;

/** Текст с историей: раздел, запись, настройка темы. Правила истории — Revisions ядра. */
final class TextKind implements ItemKind
{
    private const RIGHTS = [Revisions::TREE => 'cms.tree', Revisions::ELEMENT => 'cms.content', Revisions::THEME => 'cms.theme'];
    private const NAMES = [Revisions::TREE => 'раздел', Revisions::ELEMENT => 'запись', Revisions::THEME => 'тема'];

    public function __construct(private readonly Revisions $revisions, private readonly int $siteId) {}

    public static function rightOf(string $type, string $action): string
    {
        return (self::RIGHTS[$type] ?? throw new ChangeError('no_object', 'object: '.implode(', ', array_keys(self::RIGHTS)))).".$action";
    }

    public function right(CmsSiteChangeSetItem $item, string $action): string
    {
        return self::rightOf($item->object_type, $action);
    }

    /** Запись этого сайта с таким полем; чужая — отказ. */
    public function record(string $type, int $id, string $field): ActiveRecord
    {
        $class = $this->revisions->classes()[$type] ?? throw new ChangeError('no_object', 'object: '.implode(', ', array_keys(self::RIGHTS)));
        if (!in_array($field, $this->revisions->fields($type), true)) {
            throw new ChangeError('no_field', "В набор входят только тексты: ".implode(', ', $this->revisions->fields($type)).". «{$field}» в набор не входит");
        }
        $record = $class::findOne($id);
        if (!$record || (int) $record->cms_site_id !== $this->siteId) {
            throw new ChangeError('gone', self::NAMES[$type]." #$id: на этом сайте такого номера нет");
        }

        return $record;
    }

    /** Настройки палитры тема вставляет в CSS без экранирования, поэтому в черновик попадает только проверенное. */
    public static function assertValue(string $type, string $field, ?string $value): void
    {
        if ($type === Revisions::THEME && ($error = Palette::error($field, $value))) {
            throw new ChangeError('bad_value', $error.'. Ничего не изменено');
        }
        if ($field === 'meta_title' && mb_strlen((string) $value) > SiteBlocks::META_LENGTH) {
            throw new ChangeError('too_long', 'meta_title вместе с тегом блока — не больше '.SiteBlocks::META_LENGTH.' знаков, а здесь '.mb_strlen((string) $value).'. Ничего не изменено');
        }
        if ($type === Revisions::TREE && $field === PageView::FIELD) {
            PageView::assertName($value, (int) \Yii::$app->skeeks->site->id);
        }
    }

    private function live(CmsSiteChangeSetItem $item): ActiveRecord
    {
        return $this->record($item->object_type, (int) $item->object_id, $item->field);
    }

    public function title(CmsSiteChangeSetItem $item): string
    {
        try {
            $record = $this->live($item);
            $name = $record instanceof CmsTheme ? (string) $record->code : (string) $record->name;
        } catch (ChangeError) {
            $name = 'удалён';
        }

        return self::NAMES[$item->object_type]." «{$name}» (#{$item->object_id}), {$item->field}";
    }

    public function describe(CmsSiteChangeSetItem $item): array
    {
        return ['object' => $item->object_type, 'id' => (int) $item->object_id, 'field' => $item->field];
    }

    public function records(CmsSiteChangeSetItem $item): array
    {
        return [$this->live($item)];
    }

    public function state(CmsSiteChangeSetItem $item): string
    {
        return $this->revisions->state($this->live($item))[$item->field]['revision'];
    }

    /** Вторая половина состояния — отпечаток самого текста: правка мимо истории тоже видна. */
    private static function print(string $state): string
    {
        return substr($state, strpos($state, '-') + 1);
    }

    public function isBase(CmsSiteChangeSetItem $item): bool
    {
        return self::print($this->state($item)) === self::print($item->base_state);
    }

    public function isDraft(CmsSiteChangeSetItem $item): bool
    {
        return $this->revisions->value($this->live($item), $item->field) === $item->content;
    }

    public function author(CmsSiteChangeSetItem $item): string
    {
        $last = $this->revisions->query($item->object_type, (int) $item->object_id, $item->field)->with('createdBy')->limit(1)->one();

        return $last && $last->hash === self::print($this->state($item)) ? self::who($last) : 'изменено в обход истории';
    }

    private static function who(CmsSiteRevision $revision): string
    {
        return implode(', ', array_filter([
            \Yii::$app->formatter->asDatetime($revision->created_at, 'php:d.m.Y H:i'),
            $revision->getIsAuthored() ? ($revision->createdBy ? (string) $revision->createdBy->shortDisplayName : null) : 'автор неизвестен',
            $revision->getIsAuthored() ? ($revision->client !== '' ? $revision->client : CmsSiteRevision::sources()[$revision->source] ?? $revision->source) : null,
        ]));
    }

    public function publish(CmsSiteChangeSetItem $item): void
    {
        $result = $this->revisions->set($this->live($item), $item->field, $item->content, $item->base_state);
        $item->before_id = $result['changed'] ? (int) $result['before']->id : null;
        $item->after_id = $result['changed'] ? (int) $result['after']->id : null;
    }

    public function later(CmsSiteChangeSetItem $item): array
    {
        $after = $item->after_id ? CmsSiteRevision::findOne($item->after_id) : null;
        if (!$after) {
            return [];
        }

        return array_map(fn ($change) => $change['revision'] ? self::who($change['revision']) : 'изменено в обход истории', $this->revisions->later($this->live($item), $item->field, $after));
    }

    public function isReturned(CmsSiteChangeSetItem $item): bool
    {
        return !$item->after_id || self::print($this->state($item)) === $this->before($item)->hash;
    }

    private function before(CmsSiteChangeSetItem $item): CmsSiteRevision
    {
        return CmsSiteRevision::findOne($item->before_id) ?? throw new ChangeError('no_history', $this->title($item).': прежнего текста уже нет в истории');
    }

    public function revert(CmsSiteChangeSetItem $item): void
    {
        // Чужие правки уже показаны и подтверждены для всего набора: состояние сверено под теми же замками.
        $this->revisions->restore($this->before($item), $this->state($item), true);
    }

    public function texts(CmsSiteChangeSetItem $item): array
    {
        return ['published' => [$item->field => $this->revisions->value($this->live($item), $item->field)], 'draft' => [$item->field => $item->content]];
    }

    /**
     * Настройки темы лежат в одном поле базы: шапка, подвал и CSS вместе могут в него не поместиться. Публикация отказала
     * бы, поэтому и проверка, и предпросмотр говорят об этом раньше.
     *
     * @param CmsSiteChangeSetItem[] $items
     */
    public function overflow(array $items): ?string
    {
        $drafts = [];
        foreach ($items as $item) {
            if ($item->kind === 'text' && $item->object_type === Revisions::THEME) {
                $drafts[(int) $item->object_id][$item->field] = $item->content;
            }
        }
        $column = strtolower((string) CmsTheme::getTableSchema()->getColumn('config')?->dbType);
        $room = ['text' => 65535, 'mediumtext' => 16777215][$column] ?? PHP_INT_MAX;
        foreach ($drafts as $id => $values) {
            $theme = $this->record(Revisions::THEME, $id, array_key_first($values));
            $size = strlen(serialize(array_filter($values, fn ($value) => $value !== null) + array_diff_key((array) $theme->config, $values)));
            if ($size > $room) {
                return "Настройки темы «{$theme->code}» вместе с шапкой, подвалом и CSS из набора — ".ceil($size / 1024).' КБ, в базе место есть на '.intdiv($room, 1024).' КБ';
            }
        }

        return null;
    }

    public function addedScripts(CmsSiteChangeSetItem $item, bool $return = false): array
    {
        // Вид и секции страницы — вместе: ChangeSets::pages(). Из заголовка и описания берётся только текст, код там не выполняется.
        if ($item->field === PageView::FIELD || in_array($item->field, SiteBlocks::META, true) || $return && !$item->after_id) {
            return [];
        }
        $now = $this->revisions->value($this->live($item), $item->field);

        return Executable::added($now, $return ? $this->before($item)->getText() : $item->content, $item->field);
    }

    public function show(CmsSiteChangeSetItem $item, Drafts $drafts): void
    {
        $drafts->text($item->object_type, (int) $item->object_id, $item->field, $item->content);
    }

    public function trusted(CmsSiteChangeSetItem $item): array
    {
        return in_array($item->field, ['description_short', 'description_full', 'header_custom_html', 'footer_custom_html'], true) ? [$item->field => (string) $item->content] : [];
    }

    /** Блоки в заголовке и описании страницы. @return array{errors: list<Issue>, warnings: list<Issue>} */
    public function meta(CmsSiteChangeSetItem $item, SiteBlocks $after): array
    {
        if (in_array($item->field, SiteBlocks::META, true)) {
            try {
                return $after->checkMeta((string) $item->content, $item->field, CurrentPage::of($this->live($item)));
            } catch (ChangeError) {
                // Удалено: об этом скажет сам предмет.
            }
        }

        return ['errors' => [], 'warnings' => []];
    }

    public function page(CmsSiteChangeSetItem $item): ?array
    {
        return $item->object_type === Revisions::THEME ? null : [$item->object_type, (int) $item->object_id];
    }

    /** Текст, каким он станет после возврата. */
    public function former(CmsSiteChangeSetItem $item): string
    {
        return (string) $this->before($item)->getText();
    }
}
