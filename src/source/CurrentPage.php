<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\controllers\ContentElementController;
use skeeks\cms\controllers\TreeController;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsTree;
use yii\db\ActiveRecord;

/** Что открыто сейчас: значение current в параметрах блока, page и section в шаблоне. */
final class CurrentPage
{
    private function __construct(
        /** section — страница раздела, record — страница записи, brand и collection — страницы магазина (код их PageSource), other — остальное: поиск, кабинет, сохранённый фильтр */
        public readonly string $kind,
        public readonly ?CmsTree $section,
        public readonly ?CmsContentElement $element,
        /** Запись другого пакета, чья страница открыта: бренд, коллекция. */
        private readonly ?ActiveRecord $record = null,
        private readonly ?PageSource $owner = null,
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
        if ($kind === 'other' && $controller) {
            foreach (\Yii::$app->params['siteBlocks']['pageSources'] ?? [] as $source => $config) {
                $owner = $config ? \Yii::createObject($config) : null;
                if ($record = $owner?->openedRecord()) {
                    return new self($source, $section, null, $record, $owner);
                }
            }
        }

        return new self($kind, $section, $element);
    }

    /** Страница записи другого пакета. @param string $source код её источника: brand, collection */
    public static function owned(string $source, PageSource $owner, ActiveRecord $record): self
    {
        return new self($source, null, null, $record, $owner);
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

    /** Что открыто, коротко: для ключа порции. @return array{0: string, 1: int, 2: int} */
    public function reference(): array
    {
        return [$this->kind, (int) $this->section?->id, (int) ($this->element ?? $this->record)?->id];
    }

    /**
     * Та же страница по reference(). Раздел и запись проверяются заново: закрытая с тех пор страница уже не открыта.
     *
     * @return self|null null — страницы этому посетителю больше нет
     */
    public static function restore(array $reference, SourceContext $context): ?self
    {
        [$kind, $sectionId, $recordId] = $reference;
        $section = $sectionId ? SectionRecords::visible($context)->andWhere([CmsTree::tableName().'.id' => $sectionId])->one() : null;
        if ($sectionId && !$section) {
            return null;
        }
        if (!$recordId) {
            return new self($kind, $section, null);
        }
        if ($kind === 'record') {
            $element = ContentRecords::visible(CmsContentElement::find(), $context, null)->andWhere([CmsContentElement::tableName().'.id' => $recordId])->one();

            return $element ? new self($kind, $section, $element) : null;
        }
        $config = \Yii::$app->params['siteBlocks']['pageSources'][$kind] ?? null;
        $owner = $config ? \Yii::createObject($config) : null;
        $record = $owner?->recordById($recordId);

        return $record && $record->is_active ? new self($kind, $section, null, $record, $owner) : null;
    }

    /** Отличает одну страницу от другой в ключе кеша. */
    public function key(): string
    {
        return "{$this->kind}:".(int) $this->section?->id.':'.(int) ($this->element ?? $this->record)?->id;
    }

    /**
     * Какую запись этого источника значит current: на странице бренда — его самого, на странице коллекции — её и её бренд.
     *
     * @return int|null 0 — страница такая, но записи у неё нет (коллекция без бренда): список по ней пустой; null — на этой странице current её не называет
     */
    public function idOf(string $source): ?int
    {
        return $this->record ? $this->owner->currentId($source, $this->record) : null;
    }

    /** @return array{name: ?string, url: ?string, kind: string} */
    public function page(): array
    {
        $record = $this->record ?? ($this->kind === 'record' ? $this->element : ($this->kind === 'section' ? $this->section : null));

        return ['name' => $record ? (string) $record->name : null, 'url' => $record ? (string) $record->getUrl() : null, 'kind' => $this->kind];
    }

    /** @return array{id: int, code: ?string, name: string, url: string}|null */
    public function section(): ?array
    {
        return $this->section ? ['id' => (int) $this->section->id, 'code' => $this->section->code, 'name' => (string) $this->section->name, 'url' => (string) $this->section->getUrl()] : null;
    }
}
