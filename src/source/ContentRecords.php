<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsSavedFilter;
use skeeks\cms\query\CmsContentElementActiveQuery;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;
use yii\db\Query;
use yii\helpers\Url;

/**
 * Записи видов содержимого: какие видны посетителю и какие поля отдаются. Одно правило и для списка, и для связанной записи.
 *
 * $path — где записи стоят в шаблоне: '' — сам элемент, 'props.city' — поле-ссылка, 'props.cities[]' — множественная.
 */
final class ContentRecords
{
    private const IMAGES = 20;
    private const QUESTIONS = 100;

    /** @return array<string, Type> */
    public static function fields(SourceContext $context, ?int $contentId): array
    {
        return [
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
            'section' => Type::link('section', fn () => SectionRecords::fields($context))->about('Раздел записи'),
            'props' => Properties::content((int) $context->site->id, $contentId, $context)->type($context),
        ];
    }

    /** Поля, которые есть только у открытой записи: на её собственной странице. @return array<string, Type> */
    public static function ownFields(): array
    {
        return ['faq' => Type::list(Type::object('faq', ['question' => Type::string(), 'answer' => Type::html()]))->about('Вопросы и ответы записи')];
    }

    /** @return list<array{question: string, answer: ?string}> показываемые вопросы записи, в порядке админки */
    public static function faq(CmsContentElement $model, SourceContext $context): array
    {
        $rows = (new Query)->select(['f.name', 'f.response'])->from(['f' => '{{%cms_faq}}'])->innerJoin(['l' => '{{%cms_faq2content_element}}'], 'l.cms_faq_id = f.id')
            ->andWhere(['l.cms_content_element_id' => $model->id, 'f.is_active' => 1])->orderBy(['f.priority' => SORT_ASC, 'f.id' => SORT_ASC])->limit(self::QUESTIONS)->all(\Yii::$app->db);

        return array_map(fn ($row) => ['question' => (string) $row['name'], 'answer' => $context->html($row['response'])], $rows);
    }

    /** Сайт, включена, срок публикации «сейчас», доступ посетителя. */
    public static function visible(CmsContentElementActiveQuery $query, SourceContext $context, ?int $contentId): CmsContentElementActiveQuery
    {
        $table = CmsContentElement::tableName();
        $types = $contentId ? [ContentTypes::byId($contentId, $context)] : ContentTypes::all($context);
        $types = array_filter($types, fn ($type) => $type && $type['active']);
        $query->cmsSite($context->site)->active()->andWhere(["$table.content_id" => array_column($types, 'id')])
            // Дата не заполнена — ограничения нет: запись включена.
            ->andWhere(['or', ["$table.published_at" => null], ['<=', "$table.published_at", $context->now]])
            ->andWhere(['or', ["$table.published_to" => null], ['>=', "$table.published_to", $context->now]]);
        $restricted = array_column(array_filter($types, fn ($type) => $type['restricted']), 'id');
        if ($restricted && ($hidden = self::hidden($restricted))) {
            $query->andWhere(['not in', "$table.id", $hidden]);
        }
        foreach ($types as $type) {
            $context->watch($type['id']);
        }

        return $query;
    }

    /** Поля, которые нужны из таблицы записей. */
    public static function columns(SourceContext $context, string $path): array
    {
        $columns = ['id', 'code', 'name', 'content_id', 'tree_id', 'cms_site_id', 'published_at', 'show_counter', 'image_id', 'image_full_id'];
        foreach (['intro' => 'description_short', 'text' => 'description_full'] as $field => $column) {
            if ($context->uses(self::join($path, $field))) {
                $columns[] = $column;
            }
        }

        return array_map(fn ($column) => CmsContentElement::tableName().".$column", $columns);
    }

    /** @return array<int, array<string, mixed>> номер => запись; недоступной нет */
    public static function linked(array $ids, ?int $contentId, SourceContext $context, string $path): array
    {
        if (!$ids) {
            return [];
        }
        $models = self::visible(CmsContentElement::find(), $context, $contentId)->andWhere([CmsContentElement::tableName().'.id' => $ids])->select(self::columns($context, $path))->all();

        return self::rows($models, $contentId, $context, $path);
    }

    /**
     * @param list<CmsContentElement> $models
     * @return array<int, array<string, mixed>> номер => запись, в порядке $models
     */
    public static function rows(array $models, ?int $contentId, SourceContext $context, string $path): array
    {
        $uses = fn (string $field) => $context->uses(self::join($path, $field));
        $ids = array_map(fn ($model) => (int) $model->id, $models);
        $images = $uses('images') ? Files::linked('{{%cms_content_element_image}}', 'content_element_id', $ids, self::IMAGES, $context) : [];
        $files = Files::load([
            ...($uses('image') ? array_map(fn ($model) => $model->image_id, $models) : []),
            ...($uses('image_full') ? array_map(fn ($model) => $model->image_full_id, $models) : []),
            ...array_merge(...array_values($images)),
        ]);
        $sections = $uses('section') ? SectionRecords::linked(array_map(fn ($model) => (int) $model->tree_id, $models), $context, self::join($path, 'section')) : [];
        $urls = $uses('url') ? self::urls($models, $context) : [];
        $values = $uses('props') ? Properties::content((int) $context->site->id, $contentId, $context)->values($ids, $context, self::join($path, 'props')) : [];

        $rows = [];
        foreach ($models as $model) {
            $id = (int) $model->id;
            $name = (string) $model->name;
            $image = fn ($fileId) => $context->image($files[(int) $fileId] ?? null, $name, (string) $model->code);
            $rows[$id] = [
                'id' => $id, 'code' => $model->code, 'name' => $name, 'url' => $urls[$id] ?? null,
                'date' => $model->published_at ? (int) $model->published_at : null,
                'intro' => $uses('intro') ? $context->html($model->description_short) : null,
                'text' => $uses('text') ? $context->html($model->description_full) : null,
                'image' => $image($model->image_id), 'image_full' => $image($model->image_full_id),
                'images' => array_values(array_filter(array_map($image, $images[$id] ?? []))),
                'views' => (int) $model->show_counter,
                'section' => $sections[(int) $model->tree_id] ?? null,
                'props' => $values[$id] ?? [],
            ];
        }

        return $rows;
    }

    /**
     * От чего зависят записи и всё, что шаблон взял по связям.
     *
     * @return list<string>|null метки кеша; null — среди связанных есть записи с собственным доступом
     */
    public static function tags(?int $contentId, SourceContext $context, string $path): ?array
    {
        $siteId = (int) $context->site->id;
        $types = $contentId ? [ContentTypes::byId($contentId, $context)] : ContentTypes::all($context);
        if (array_filter($types, fn ($type) => $type && $type['active'] && $type['restricted'])) {
            return null;
        }
        $tags = [DataTags::schema(), $contentId ? DataTags::content($siteId, $contentId) : DataTags::contents($siteId)];
        foreach (['props' => fn (string $at) => Properties::content($siteId, $contentId, $context)->tags($context, $at),
            'section' => fn (string $at) => SectionRecords::tags($context, $at)] as $field => $inner) {
            if ($context->uses(self::join($path, $field))) {
                $more = $inner(self::join($path, $field));
                if ($more === null) {
                    return null;
                }
                array_push($tags, ...$more);
            }
        }

        return $tags;
    }

    /** Ближайшая минута, когда список изменится сам: выйдет или скроется запись, своя или связанная, — или кончится срок данных (SourceContext::expire()). */
    public static function nextChange(SourceContext $context): ?int
    {
        $times = [$context->until()];
        foreach ($context->watched() ? ['published_at', 'published_to'] : [] as $column) {
            $times[] = (new Query)->from(CmsContentElement::tableName())->andWhere(['cms_site_id' => $context->site->id, 'content_id' => $context->watched(), 'active' => 'Y'])
                ->andWhere(['>', $column, $context->now])->min($column, \Yii::$app->db);
        }
        $times = array_filter($times);

        return $times ? (int) min($times) : null;
    }

    public static function join(string $path, string $field): string
    {
        return $path === '' ? $field : "$path.$field";
    }

    /** Записи, доступ к которым выдаётся отдельно и этому посетителю не выдан — как на странице записи. */
    private static function hidden(array $contentIds): array
    {
        $prefix = 'cms/cms-content-element__';
        $ids = (new Query)->select('e.id')->from(['e' => CmsContentElement::tableName()])
            ->innerJoin(['a' => '{{%auth_item}}'], 'a.name = CONCAT(:prefix, e.id)', [':prefix' => $prefix])
            ->andWhere(['e.content_id' => $contentIds, 'a.type' => 2])->column(\Yii::$app->db);
        $user = \Yii::$app->get('user', false);

        return array_values(array_filter($ids, fn ($id) => !$user || !$user->can($prefix.$id)));
    }

    /** То же, что CmsContentElement::getUrl(), но сохранённые фильтры читаются разом, а не запросом на запись. */
    private static function urls(array $models, SourceContext $context): array
    {
        $byContent = [];
        foreach ($models as $model) {
            $byContent[(int) $model->content_id][] = $model;
        }
        $urls = [];
        foreach ($byContent as $contentId => $list) {
            $type = ContentTypes::byId($contentId, $context);
            if (!$type || !$type['page']) {
                continue;
            }
            $filters = [];
            if ($type['filterType'] && ($tree = CmsContentElement::getContentMainTreeForSavedFilter($contentId))) {
                $filters = CmsSavedFilter::find()->cmsSite()->andWhere(['cms_tree_id' => $tree->id, 'value_content_element_id' => array_map(fn ($model) => $model->id, $list)])
                    ->indexBy('value_content_element_id')->all();
            }
            foreach ($list as $model) {
                $urls[(int) $model->id] = isset($filters[$model->id])
                    ? Url::to(['/cms/saved-filter/view', 'model' => $filters[$model->id]])
                    : Url::to(['/cms/content-element/view', 'model' => $model]);
            }
        }

        return $urls;
    }
}
