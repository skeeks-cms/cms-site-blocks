<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\PageView;
use skeeks\siteblocks\template\Type;

/** Разделы: какие видны посетителю и какие поля отдаются. Одно правило и для списка, и для связанного раздела. */
final class SectionRecords
{
    private const IMAGES = 20;

    /** @return array<string, Type> */
    public static function fields(SourceContext $context): array
    {
        return [
            'id' => Type::int()->about('Номер'),
            'code' => Type::string()->about('Код'),
            'name' => Type::string()->about('Название'),
            'url' => Type::url()->about('Адрес'),
            'intro' => Type::html()->about('Краткий текст'),
            'text' => Type::html()->about('Полный текст'),
            'image' => Type::image()->about('Главная картинка'),
            'image_full' => Type::image()->about('Вторая картинка'),
            'images' => Type::list(Type::image())->about('Фотографии'),
            'props' => Properties::tree($context)->type($context),
        ] + MoreFields::types('section', $context);
    }

    /** Действующие разделы этого сайта. */
    public static function visible(SourceContext $context): \skeeks\cms\query\CmsActiveQuery
    {
        $table = CmsTree::tableName();

        return CmsTree::find()->andWhere(["$table.cms_site_id" => (int) $context->site->id, "$table.active" => 'Y']);
    }

    /** @param list<string> $paths где эти разделы стоят в шаблоне: у вложенных уровней списка их несколько */
    public static function columns(SourceContext $context, array $paths): array
    {
        $columns = ['id', 'pid', 'code', 'dir', 'level', 'name', 'cms_site_id', 'redirect', 'redirect_tree_id', 'image_id', 'image_full_id'];
        foreach (['intro' => 'description_short', 'text' => 'description_full'] as $field => $column) {
            if (self::uses($context, $paths, $field)) {
                $columns[] = $column;
            }
        }
        if (self::uses($context, $paths, 'text')) {
            $columns[] = PageView::FIELD;
        }

        return array_map(fn ($column) => CmsTree::tableName().".$column", $columns);
    }

    /** @return array<int, array<string, mixed>> номер => раздел; недоступного нет */
    public static function linked(array $ids, SourceContext $context, string $path): array
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if (!$ids) {
            return [];
        }

        return self::rows(self::visible($context)->andWhere([CmsTree::tableName().'.id' => $ids])->select(self::columns($context, [$path]))->all(), $context, [$path]);
    }

    /**
     * @param list<CmsTree> $trees
     * @param list<string> $paths
     * @return array<int, array<string, mixed>> номер => раздел
     */
    public static function rows(array $trees, SourceContext $context, array $paths): array
    {
        $uses = fn (string $field) => self::uses($context, $paths, $field);
        $ids = array_map(fn ($tree) => (int) $tree->id, $trees);
        $images = $uses('images') ? Files::linked('{{%cms_tree_image}}', 'tree_id', $ids, self::IMAGES, $context) : [];
        $files = Files::load([
            ...($uses('image') ? array_map(fn ($tree) => $tree->image_id, $trees) : []),
            ...($uses('image_full') ? array_map(fn ($tree) => $tree->image_full_id, $trees) : []),
            ...array_merge(...array_values($images)),
        ]);
        $urls = $uses('url') ? Sections::urls($trees) : [];
        $values = [];
        foreach ($paths as $path) {
            $at = ContentRecords::join($path, 'props');
            foreach ($context->uses($at) ? Properties::tree($context)->values($ids, $context, $at) : [] as $id => $row) {
                $values[$id] = ($values[$id] ?? []) + $row;
            }
        }
        $more = MoreFields::values('section', $ids, $context, $paths);
        $rows = [];
        foreach ($trees as $tree) {
            $id = (int) $tree->id;
            // Прежний текст страницы из секций посетитель на ней не видит — не должен увидеть и в списке.
            $sectioned = $uses('text') && PageState::isPage($tree);
            $sectioned and $context->notice('section.text', "Раздел «{$tree->name}» собран из секций, поле text у него пустое");
            $image = fn ($fileId) => $context->image($files[(int) $fileId] ?? null, (string) $tree->name, (string) $tree->code);
            $rows[$id] = [
                'id' => $id, 'code' => $tree->code, 'name' => (string) $tree->name, 'url' => $urls[$id] ?? null,
                'intro' => $uses('intro') ? $context->html($tree->description_short) : null,
                'text' => $uses('text') ? ($sectioned ? '' : $context->html($tree->description_full)) : null,
                'image' => $image($tree->image_id), 'image_full' => $image($tree->image_full_id),
                'images' => array_values(array_filter(array_map($image, $images[$id] ?? []))),
                'props' => $values[$id] ?? [],
            ] + ($more[$id] ?? []);
        }

        return $rows;
    }

    /** @return list<string>|null см. ContentRecords::tags() */
    public static function tags(SourceContext $context, string $path): ?array
    {
        $tags = [DataTags::tree((int) $context->site->id), DataTags::schema()];
        $at = ContentRecords::join($path, 'props');
        if ($context->uses($at)) {
            $more = Properties::tree($context)->tags($context, $at);
            if ($more === null) {
                return null;
            }
            array_push($tags, ...$more);
        }
        $more = MoreFields::tags('section', $context, [$path]);

        return $more === null ? null : [...$tags, ...$more];
    }

    private static function uses(SourceContext $context, array $paths, string $field): bool
    {
        foreach ($paths as $path) {
            if ($context->uses(ContentRecords::join($path, $field))) {
                return true;
            }
        }

        return false;
    }
}
