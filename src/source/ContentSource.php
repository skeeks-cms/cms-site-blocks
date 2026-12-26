<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsSavedFilter;
use skeeks\cms\models\CmsTree;
use skeeks\cms\query\CmsContentElementActiveQuery;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;
use yii\helpers\Url;

/**
 * Записи одного вида содержимого: статьи, работы, дилеры, вопросы.
 *
 * Показываются записи этого сайта, включённые, со сроком публикации «сейчас». Запись с собственным доступом
 * (is_access_check_element) — только тому, кому он выдан, и такой блок в общий кеш не попадает.
 */
final class ContentSource implements SourceInterface
{
    use ListTrait;

    private const IMAGES = 20;

    public function title(): string
    {
        return 'Записи: статьи, работы, вопросы и другие виды содержимого';
    }

    public function params(): array
    {
        return ['content' => Param::code('Вид содержимого: код')->required()]
            + ['section' => Param::code('Раздел записей: код или путь'), 'subsections' => Param::bool('Вместе с подразделами', true)]
            + $this->listParams(['own', 'name', 'name-desc', 'date', 'date-asc', 'popular']);
    }

    public function type(?array $params, SourceContext $context): Type
    {
        $content = isset($params['content']) ? ContentTypes::get($params['content'], $context)['id'] : null;

        return Type::object('content', fn () => [
            'id' => Type::int()->about('Номер'),
            'code' => Type::string()->about('Код'),
            'name' => Type::string()->about('Название'),
            'url' => Type::url()->about('Адрес страницы; пусто, если своих страниц у записей нет'),
            'date' => Type::date()->about('Дата публикации'),
            'intro' => Type::html()->about('Краткий текст'),
            'text' => Type::html()->about('Полный текст'),
            'image' => Type::image()->about('Главная картинка'),
            'image_full' => Type::image()->about('Вторая картинка'),
            'images' => Type::list(Type::image())->about('Фотографии'),
            'views' => Type::int()->about('Просмотров'),
            'section' => Type::link('section', ['name' => Type::string(), 'url' => Type::url()])->about('Раздел записи'),
            'props' => Properties::content((int) $context->site->id, $content, $context)->type(),
        ])->about('Запись');
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        $content = ContentTypes::get($params['content'], $context);
        $siteId = (int) $context->site->id;
        $properties = Properties::content($siteId, $content['id'], $context);
        $now = time();
        $table = CmsContentElement::tableName();

        $query = CmsContentElement::find()->cmsSite($context->site)->active()->andWhere(["$table.content_id" => $content['id']])
            // Дата не заполнена — ограничения нет: запись включена.
            ->andWhere(['or', ["$table.published_at" => null], ['<=', "$table.published_at", $now]])
            ->andWhere(['or', ["$table.published_to" => null], ['>=', "$table.published_to", $now]]);
        if ($content['restricted'] && ($hidden = $this->hidden($content['id']))) {
            $query->andWhere(['not in', "$table.id", $hidden]);
        }
        if (isset($params['section'])) {
            $this->inSection($query, Sections::find($params['section'], $siteId), $params['subsections']);
        }
        $this->filterList($query, $params, $table, $properties);
        $this->sortList($query, $params, $table, [
            'own' => ["$table.priority" => SORT_ASC, "$table.id" => SORT_ASC],
            'name' => ["$table.name" => SORT_ASC, "$table.id" => SORT_ASC],
            'name-desc' => ["$table.name" => SORT_DESC, "$table.id" => SORT_DESC],
            'date' => ["$table.published_at" => SORT_DESC, "$table.id" => SORT_DESC],
            'date-asc' => ["$table.published_at" => SORT_ASC, "$table.id" => SORT_ASC],
            'popular' => ["$table.show_counter" => SORT_DESC, "$table.id" => SORT_DESC],
        ]);

        $columns = ['id', 'code', 'name', 'content_id', 'tree_id', 'cms_site_id', 'published_at', 'show_counter', 'image_id', 'image_full_id'];
        foreach (['intro' => 'description_short', 'text' => 'description_full'] as $field => $column) {
            if ($context->uses($field)) {
                $columns[] = $column;
            }
        }
        $models = $query->select(array_map(fn ($column) => "$table.$column", $columns))->limit($params['limit'])->all();
        $ids = array_map(fn ($model) => (int) $model->id, $models);

        $images = $context->uses('images') ? Files::linked('{{%cms_content_element_image}}', 'content_element_id', $ids, self::IMAGES, $context) : [];
        $files = Files::load([
            ...($context->uses('image') ? array_map(fn ($model) => $model->image_id, $models) : []),
            ...($context->uses('image_full') ? array_map(fn ($model) => $model->image_full_id, $models) : []),
            ...array_merge(...array_values($images)),
        ]);
        $sections = $context->uses('section') ? $this->sections($models, $siteId) : [];
        $urls = $context->uses('url') && $content['page'] ? $this->urls($models, $content) : [];
        $values = $properties->values($ids, $context);

        $items = $origins = [];
        foreach ($models as $model) {
            $id = (int) $model->id;
            $name = (string) $model->name;
            $image = fn ($fileId) => $context->image($files[(int) $fileId] ?? null, $name, (string) $model->code);
            $items[] = [
                'id' => $id, 'code' => $model->code, 'name' => $name, 'url' => $urls[$id] ?? null,
                'date' => $model->published_at ? (int) $model->published_at : null,
                'intro' => $context->uses('intro') ? $context->html($model->description_short) : null,
                'text' => $context->uses('text') ? $context->html($model->description_full) : null,
                'image' => $image($model->image_id), 'image_full' => $image($model->image_full_id),
                'images' => array_values(array_filter(array_map($image, $images[$id] ?? []))),
                'views' => (int) $model->show_counter,
                'section' => $sections[(int) $model->tree_id] ?? null,
                'props' => $values[$id] ?? [],
            ];
            $origins[] = "content_element:$id";
        }

        return new ItemList($items, $origins, $this->nextChange($siteId, $content['id'], $now));
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        $content = ContentTypes::get($params['content'], $context);
        if ($content['restricted']) {
            return null;
        }
        $siteId = (int) $context->site->id;

        return new CacheRule([DataTags::content($siteId, $content['id']), DataTags::tree($siteId), DataTags::schema(), DataTags::files()]);
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        $scopes = isset($params['section']) ? [['tree', (int) Sections::find($params['section'], (int) $context->site->id)->id]] : [];

        return [...$scopes, ['content', ContentTypes::get($params['content'], $context)['id']]];
    }

    /** Основной раздел записи или дополнительный. */
    private function inSection(CmsContentElementActiveQuery $query, CmsTree $section, bool $deep): void
    {
        $ids = [(int) $section->id, ...($deep ? array_keys(Sections::below($section)) : [])];
        $table = CmsContentElement::tableName();
        $query->andWhere(['or', ["$table.tree_id" => $ids],
            ["$table.id" => (new \yii\db\Query)->select('element_id')->from('{{%cms_content_element_tree}}')->andWhere(['tree_id' => $ids])]]);
    }

    /** Записи, доступ к которым выдаётся отдельно и этому посетителю не выдан — как на странице записи. */
    private function hidden(int $contentId): array
    {
        $prefix = 'cms/cms-content-element__';
        $names = (new \yii\db\Query)->select('e.id')->from(['e' => CmsContentElement::tableName()])
            ->innerJoin(['a' => '{{%auth_item}}'], 'a.name = CONCAT(:prefix, e.id)', [':prefix' => $prefix])
            ->andWhere(['e.content_id' => $contentId, 'a.type' => 2])->column(\Yii::$app->db);
        $user = \Yii::$app->get('user', false);

        return array_values(array_filter($names, fn ($id) => !$user || !$user->can($prefix.$id)));
    }

    /** @return array<int, array{name: string, url: ?string}> */
    private function sections(array $models, int $siteId): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($model) => (int) $model->tree_id, $models))));
        $trees = $ids ? CmsTree::find()->select(['id', 'name', 'code', 'dir', 'level', 'cms_site_id', 'redirect', 'redirect_tree_id'])
            ->andWhere(['id' => $ids, 'cms_site_id' => $siteId, 'active' => 'Y'])->all() : [];
        $urls = Sections::urls($trees);
        $result = [];
        foreach ($trees as $tree) {
            $result[(int) $tree->id] = ['name' => (string) $tree->name, 'url' => $urls[(int) $tree->id]];
        }

        return $result;
    }

    /** То же, что CmsContentElement::getUrl(), но сохранённые фильтры читаются разом, а не запросом на запись. */
    private function urls(array $models, array $content): array
    {
        $filters = [];
        if ($content['filterType'] && $models && ($tree = CmsContentElement::getContentMainTreeForSavedFilter($content['id']))) {
            $filters = CmsSavedFilter::find()->cmsSite()->andWhere(['cms_tree_id' => $tree->id, 'value_content_element_id' => array_map(fn ($model) => $model->id, $models)])
                ->indexBy('value_content_element_id')->all();
        }
        $urls = [];
        foreach ($models as $model) {
            $urls[(int) $model->id] = isset($filters[$model->id])
                ? Url::to(['/cms/saved-filter/view', 'model' => $filters[$model->id]])
                : Url::to(['/cms/content-element/view', 'model' => $model]);
        }

        return $urls;
    }

    /** Ближайшая минута, когда список изменится сам: выйдет или скроется запись. */
    private function nextChange(int $siteId, int $contentId, int $now): ?int
    {
        $times = [];
        foreach (['published_at', 'published_to'] as $column) {
            $times[] = (new \yii\db\Query)->from(CmsContentElement::tableName())->andWhere(['cms_site_id' => $siteId, 'content_id' => $contentId, 'active' => 'Y'])
                ->andWhere(['>', $column, $now])->min($column, \Yii::$app->db);
        }
        $times = array_filter($times);

        return $times ? (int) min($times) : null;
    }
}
