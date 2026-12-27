<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\controllers\ContentElementController;
use skeeks\cms\controllers\TreeController;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsTree;

/** Что открыто сейчас: значение current в параметрах блока, page и section в шаблоне. */
final class CurrentPage
{
    private function __construct(
        /** section — страница раздела, record — страница записи, other — остальное: поиск, кабинет, сохранённый фильтр */
        public readonly string $kind,
        public readonly ?CmsTree $section,
        public readonly ?CmsContentElement $element,
    ) {}

    public static function detect(int $siteId): self
    {
        $section = \Yii::$app->has('cms') ? \Yii::$app->cms->currentTree : null;
        $section = $section instanceof CmsTree && (int) $section->cms_site_id === $siteId ? $section : null;
        $controller = \Yii::$app->controller;
        $element = null;
        if ($controller instanceof ContentElementController && $controller->action?->id === 'view') {
            $element = $controller->getModel();
            // Запись другого сайта (is_show_on_all_sites) — не предмет отбора на этом.
            $element = $element instanceof CmsContentElement && (int) $element->cms_site_id === $siteId ? $element : null;
        }
        $kind = match (true) {
            $element !== null => 'record',
            $section !== null && $controller instanceof TreeController => 'section',
            default => 'other',
        };

        return new self($kind, $section, $element);
    }

    /** Страница, у которой нет ни раздела, ни записи: ошибка 404. */
    public static function none(): self
    {
        return new self('other', null, null);
    }

    /** Страница, которую называет предпросмотр блока. */
    public static function of(CmsTree|CmsContentElement $record): self
    {
        return $record instanceof CmsContentElement ? new self('record', $record->cmsTree, $record) : new self('section', $record, null);
    }

    /** Отличает одну страницу от другой в ключе кеша. */
    public function key(): string
    {
        return "{$this->kind}:".(int) $this->section?->id.':'.(int) $this->element?->id;
    }

    /** @return array{name: ?string, url: ?string, kind: string} */
    public function page(): array
    {
        $record = $this->kind === 'record' ? $this->element : ($this->kind === 'section' ? $this->section : null);

        return ['name' => $record ? (string) $record->name : null, 'url' => $record ? (string) $record->getUrl() : null, 'kind' => $this->kind];
    }

    /** @return array{id: int, code: ?string, name: string, url: string}|null */
    public function section(): ?array
    {
        return $this->section ? ['id' => (int) $this->section->id, 'code' => $this->section->code, 'name' => (string) $this->section->name, 'url' => (string) $this->section->getUrl()] : null;
    }
}
