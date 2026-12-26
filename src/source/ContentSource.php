<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsTree;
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
final class ContentSource implements SourceInterface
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
            + $this->listParams(['own', 'name', 'name-desc', 'date', 'date-asc', 'popular'])
            + ['schema' => Param::enum('Разметка для поисковиков: faq — вопросы и ответы', ['faq'])];
    }

    public function type(?array $params, SourceContext $context): Type
    {
        $content = isset($params['content']) ? ContentTypes::get($params['content'], $context)['id'] : null;

        return Type::object('content', fn () => ContentRecords::fields($context, $content))->about('Запись');
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        $contentId = ContentTypes::get($params['content'], $context)['id'];
        $table = CmsContentElement::tableName();
        $query = ContentRecords::visible(CmsContentElement::find(), $context, $contentId);
        if (isset($params['section'])) {
            $this->inSection($query, Sections::find($params['section'], (int) $context->site->id), $params['subsections']);
        }
        $this->filterList($query, $params, $table, Properties::content((int) $context->site->id, $contentId, $context), $context, $context->page->element?->id);
        $this->sortList($query, $params, $table, [
            'own' => ["$table.priority" => SORT_ASC, "$table.id" => SORT_ASC],
            'name' => ["$table.name" => SORT_ASC, "$table.id" => SORT_ASC],
            'name-desc' => ["$table.name" => SORT_DESC, "$table.id" => SORT_DESC],
            'date' => ["$table.published_at" => SORT_DESC, "$table.id" => SORT_DESC],
            'date-asc' => ["$table.published_at" => SORT_ASC, "$table.id" => SORT_ASC],
            'popular' => ["$table.show_counter" => SORT_DESC, "$table.id" => SORT_DESC],
        ]);
        $rows = ContentRecords::rows($query->select(ContentRecords::columns($context, ''))->limit($params['limit'])->all(), $contentId, $context, '');

        return new ItemList(array_values($rows), array_map(fn ($id) => "content_element:$id", array_keys($rows)), ContentRecords::nextChange($context),
            isset($params['schema']) ? $this->questions($rows, $context) : []);
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        $tags = ContentRecords::tags(ContentTypes::get($params['content'], $context)['id'], $context, '');

        return $tags === null ? null : new CacheRule([...$tags, DataTags::tree((int) $context->site->id), DataTags::files()]);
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

    /**
     * Вопросы и ответы для разметки. Ответ — тот текст, который выводит шаблон: в разметке не бывает того, чего нет на странице.
     *
     * @return list<array{question: string, answer: string}>
     */
    private function questions(array $rows, SourceContext $context): array
    {
        $fields = array_values(array_filter(['text', 'intro'], fn ($field) => $context->uses($field)));
        if (!$fields || !$context->uses('name')) {
            throw new BlockError('schema.answer', 'Для schema="faq" шаблон выводит вопрос (item.name) и ответ (item.text или item.intro)');
        }
        $result = [];
        foreach ($rows as $row) {
            $html = $row[$fields[0]] ?? (isset($fields[1]) ? $row[$fields[1]] : null) ?? '';
            $answer = trim(preg_replace('~[\s\x{00A0}]+~u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($answer === '' || trim($row['name']) === '') {
                $context->notice('schema.empty', "У вопроса {$row['id']} нет ответа: в разметку он не вошёл");
                continue;
            }
            $result[] = ['question' => trim($row['name']), 'answer' => $answer];
        }

        return $result;
    }
}
