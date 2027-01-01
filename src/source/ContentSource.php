<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsContentElement;
use skeeks\cms\query\CmsContentElementActiveQuery;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;

/**
 * Записи одного вида содержимого: статьи, работы, дилеры, вопросы.
 *
 * Показываются записи этого сайта, включённые, со сроком публикации «сейчас». Запись с собственным доступом
 * (is_access_check_element) — только тому, кому он выдан, и такой блок в общий кеш не попадает.
 */
final class ContentSource implements SourceInterface, PageParams, CountedSource, CheckedParams, PagedSource
{
    use ListTrait;

    public function title(): string
    {
        return 'Записи: статьи, работы, вопросы и другие виды содержимого';
    }

    public function params(): array
    {
        return ['content' => Param::code('Вид содержимого: код')->required()]
            + ['section' => Param::section('Раздел записей: код, путь или current — открытый'), 'subsections' => Param::bool('Вместе с подразделами', true)]
            + $this->listParams(['own', 'name', 'name-desc', 'date', 'date-asc', 'popular'], same: true)
            + ['schema' => Param::enum('Разметка для поисковиков: faq — вопросы и ответы', ['faq'])];
    }

    public function type(?array $params, SourceContext $context): Type
    {
        $content = isset($params['content']) ? ContentTypes::get($params['content'], $context)['id'] : null;

        return Type::object('content', fn () => ContentRecords::fields($context, $content))->about('Запись');
    }

    /** Поля, у которых стоит same, => имя параметра. @return array<string, string> */
    private static function sameFields(array $params): array
    {
        $fields = [];
        foreach ($params as $name => $values) {
            if (str_starts_with($name, 'filter-') && $values === ['same']) {
                $fields[substr($name, 7)] = $name;
            }
        }

        return $fields;
    }

    public function resolve(array $params, SourceContext $context): array
    {
        $fields = self::sameFields($params);
        if (!$fields) {
            return $params;
        }
        $element = $context->page->element ?? throw new BlockError('same.missing', array_values($fields)[0].'="same" берёт значение у открытой записи, а на этой странице открыта не запись');
        $this->assertPage($params, (int) $element->content_id, $context);
        $values = Properties::content((int) $context->site->id, (int) $element->content_id, $context)->same((int) $element->id, array_map('strval', array_keys($fields)), $context);
        foreach ($fields as $field => $name) {
            $params[$name] = ['same' => $values[$field]];
        }

        return $params;
    }

    public function assertPage(array $params, ?int $contentId, SourceContext $context): void
    {
        $siteId = (int) $context->site->id;
        foreach (self::sameFields($params) as $field => $name) {
            $own = Properties::content($siteId, ContentTypes::get($params['content'], $context)['id'], $context);
            $own->assertSame((string) $field, $contentId === null ? null : Properties::content($siteId, $contentId, $context));
        }
    }

    public function check(array $params, SourceContext $context): array
    {
        return isset($params['content']) ? $this->checkFilters($params, Properties::content((int) $context->site->id, ContentTypes::get($params['content'], $context)['id'], $context), $context) : [];
    }

    private function select(array $params, SourceContext $context): CmsContentElementActiveQuery
    {
        $contentId = ContentTypes::get($params['content'], $context)['id'];
        $table = CmsContentElement::tableName();
        $query = ContentRecords::visible(CmsContentElement::find(), $context, $contentId);
        if (isset($params['section'])) {
            $this->inSection($query, $table, Sections::find($params['section'], (int) $context->site->id), $params['subsections']);
        }
        $this->filterList($query, $params, $table, Properties::content((int) $context->site->id, $contentId, $context), $context, $context->page->element?->id);
        $this->sortList($query, $params, $table, [
            'own' => ["$table.priority" => SORT_ASC, "$table.id" => SORT_ASC],
            'name' => ["$table.name" => SORT_ASC, "$table.id" => SORT_ASC],
            'name-desc' => ["$table.name" => SORT_DESC, "$table.id" => SORT_DESC],
            // Записи одного дня: сначала поле «Сортировка», затем номер.
            'date' => ["$table.published_at" => SORT_DESC, "$table.priority" => SORT_ASC, "$table.id" => SORT_DESC],
            'date-asc' => ["$table.published_at" => SORT_ASC, "$table.priority" => SORT_ASC, "$table.id" => SORT_ASC],
            'popular' => ["$table.show_counter" => SORT_DESC, "$table.id" => SORT_DESC],
        ]);

        return $query;
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        return $this->listOf($this->cut($this->select($params, $context), $params)->select(ContentRecords::columns($context, ''))->all(), $params, $context);
    }

    public function ids(array $params, SourceContext $context): array
    {
        return array_map('intval', $this->cut($this->select($params, $context), $params)->select(CmsContentElement::tableName().'.id')->column());
    }

    public function loadIds(array $ids, array $params, SourceContext $context): ItemList
    {
        $models = $ids ? $this->select($params, $context)->andWhere([CmsContentElement::tableName().'.id' => $ids])->orderBy([])->select(ContentRecords::columns($context, ''))->indexBy('id')->all() : [];

        return $this->listOf(array_values(array_filter(array_map(fn ($id) => $models[$id] ?? null, $ids))), $params, $context);
    }

    private function listOf(array $models, array $params, SourceContext $context): ItemList
    {
        $rows = ContentRecords::rows($models, ContentTypes::get($params['content'], $context)['id'], $context, '');

        return new ItemList(array_values($rows), array_map(fn ($id) => "content_element:$id", array_keys($rows)), ContentRecords::nextChange($context),
            isset($params['schema']) ? $this->questions($rows, $context) : []);
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        $contentId = ContentTypes::get($params['content'], $context)['id'];
        $this->markFilters($params, Properties::content((int) $context->site->id, $contentId, $context), $context);
        $tags = ContentRecords::tags($contentId, $context, '');

        return $tags === null ? null : new CacheRule([...$tags, DataTags::tree((int) $context->site->id), DataTags::files()]);
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        $scopes = isset($params['section']) ? [['tree', (int) Sections::find($params['section'], (int) $context->site->id)->id]] : [];

        return [...$scopes, ['content', ContentTypes::get($params['content'], $context)['id']]];
    }

    /**
     * Вопросы и возможные ответы для разметки. Какой из них выведен и выведен ли, решает платформа по готовому HTML элемента:
     * поле может стоять в невыполненной ветви условия.
     *
     * @return list<array{question: string, answers: list<string>}>
     */
    private function questions(array $rows, SourceContext $context): array
    {
        $fields = array_values(array_filter(['text', 'intro'], fn ($field) => $context->uses($field)));
        if (!$fields || !$context->uses('name')) {
            throw new BlockError('schema.answer', 'Для schema="faq" шаблон выводит вопрос (item.name) и ответ (item.text или item.intro)');
        }

        return array_map(fn ($row) => ['question' => (string) $row['name'], 'answers' => array_values(array_filter(array_map(fn ($field) => $row[$field], $fields)))], array_values($rows));
    }
}
