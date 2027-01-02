<?php
namespace skeeks\siteblocks\changes;

use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsTheme;
use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\models\CmsSiteSection;
use skeeks\siteblocks\models\CmsSiteSectionVersion;
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\models\CmsSiteViewPlace;
use skeeks\siteblocks\section\PageView;
use skeeks\siteblocks\services\PlaceStore;
use skeeks\siteblocks\SiteBlocks;
use yii\db\Query;

/** Где стоит шаблон: в других шаблонах, в местах и в текстах сайта. Блоки ищутся разбором тегов, как при показе, а не подстрокой. */
final class Usage
{
    public function __construct(private readonly SiteBlocks $blocks, private readonly int $siteId) {}

    /** @return array{templates: array<string, CmsSiteView>, cards: list<CmsSiteView>} все, кто доходит до шаблона, и среди них карточки: их ставят в тексты */
    public function templates(CmsSiteView $view): array
    {
        $store = $this->blocks->views($this->siteId);
        $templates = $view->purpose === 'fragment' ? $store->usage($view->code) : [];
        $cards = $view->purpose === 'fragment' ? array_values(array_filter($templates, fn ($user) => $user->purpose !== 'fragment')) : [$view];
        // Блок в шаблоне другого блока.
        foreach ($store->all() as $other) {
            if ($other->is_active && $other->currentVersion && in_array($other->purpose, ['card', 'page', 'insert', ...array_keys(PlaceStore::AREAS)], true)) {
                foreach ($this->blocks->templateTags($other->currentVersion->parts()) as $tag) {
                    if ($this->match($tag->attributes, $cards)) {
                        $templates[$other->code] = $other;
                    }
                }
            }
        }

        return ['templates' => $templates, 'cards' => $cards];
    }

    /** @return list<CmsSiteViewPlace> */
    public function places(array $views): array
    {
        return $views ? CmsSiteViewPlace::find()->andWhere(['cms_site_id' => $this->siteId, 'is_active' => 1, 'cms_site_view_id' => array_map(fn ($view) => (int) $view->id, $views)])->orderBy(['id' => SORT_ASC])->all() : [];
    }

    /**
     * @param list<CmsSiteView> $views
     * @return list<array{object: string, id: int, field: string, title: string, blocks: int, view: string|null}> view = null — блок без view, шаблон назначен местом
     */
    public function texts(array $views): array
    {
        $found = [];
        foreach ([[CmsTree::class, 'cms_tree', 'раздел'], [CmsContentElement::class, 'cms_content_element', 'запись']] as [$class, $type, $name]) {
            $like = array_map(fn ($field) => ['like', $field, '<sx-block'], PageView::RECORD_TEXTS);
            // Сначала база отсеивает тексты без блоков, решает разбор.
            foreach ((new Query)->select(['id', 'name', ...PageView::RECORD_TEXTS])->from($class::tableName())->andWhere(['cms_site_id' => $this->siteId])->andWhere(['or', ...$like])->orderBy(['id' => SORT_ASC])->batch(50, $class::getDb()) as $rows) {
                foreach ($rows as $row) {
                    foreach (PageView::RECORD_TEXTS as $field) {
                        array_push($found, ...$this->inText($views, (string) $row[$field], ['object' => $type, 'id' => (int) $row['id'], 'field' => $field, 'title' => "$name «{$row['name']}»"]));
                    }
                }
            }
        }
        // Секции — только те редакции, что на сайте.
        $rows = (new Query)->select(['s.id', 's.code', 'tree' => 't.name', 'v.html'])->from(['s' => CmsSiteSection::tableName()])->innerJoin(['v' => CmsSiteSectionVersion::tableName()], 'v.id = s.current_version_id')
            ->innerJoin(['t' => CmsTree::tableName()], 't.id = s.cms_tree_id')->andWhere(['s.cms_site_id' => $this->siteId])->andWhere(['like', 'v.html', '<sx-block'])->orderBy(['s.id' => SORT_ASC]);
        foreach ($rows->batch(50, CmsSiteSection::getDb()) as $batch) {
            foreach ($batch as $row) {
                array_push($found, ...$this->inText($views, (string) $row['html'], ['object' => SectionKind::TYPE, 'id' => (int) $row['id'], 'field' => 'html', 'title' => "секция «{$row['code']}», раздел «{$row['tree']}»"]));
            }
        }
        foreach (CmsTheme::find()->andWhere(['cms_site_id' => $this->siteId])->all() as $theme) {
            foreach (['header_custom_html', 'footer_custom_html'] as $field) {
                $text = is_array($theme->config) ? $theme->config[$field] ?? '' : '';
                array_push($found, ...$this->inText($views, is_string($text) ? $text : '', ['object' => 'cms_theme', 'id' => (int) $theme->id, 'field' => $field, 'title' => "тема «{$theme->code}»"]));
            }
        }

        return $found;
    }

    private function inText(array $views, string $html, array $place): array
    {
        $count = [];
        foreach (SiteBlocks::tagsOf($html) as $tag) {
            if ($this->match($tag->attributes, $views)) {
                $key = $tag->attributes['view'] ?? '';
                $count[$key] = ($count[$key] ?? 0) + 1;
            }
        }

        return array_map(fn ($code, $blocks) => $place + ['blocks' => $blocks, 'view' => $code === '' ? null : (string) $code], array_keys($count), $count);
    }

    /** @param list<CmsSiteView> $views */
    private function match(array $attributes, array $views): bool
    {
        foreach ($views as $view) {
            if (isset($attributes['view']) ? $attributes['view'] === $view->code : $view->purpose === 'card' && ($attributes['type'] ?? '') === $view->source && array_filter($this->places([$view]), fn ($place) => PlaceStore::sourceOf($place) !== null)) {
                return true;
            }
        }

        return false;
    }
}
