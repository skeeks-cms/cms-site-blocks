<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\template\Type;

/** Поля записи от других пакетов: params['siteBlocks']['fields'][вид записи]. FieldSource */
final class MoreFields
{
    /** Поля самого раздела и пункта меню: чужое с таким именем не добавляется и ни на что не влияет. */
    private const OWN = ['id', 'code', 'name', 'url', 'intro', 'text', 'image', 'image_full', 'images', 'props', 'items', 'active', 'open'];

    /** @return array<string, Type> */
    public static function types(string $kind, SourceContext $context): array
    {
        $types = [];
        foreach (self::sources($kind) as $source) {
            $types += array_diff_key($source->fields($context), array_flip(self::OWN));
        }

        return $types;
    }

    /**
     * @param list<int> $ids
     * @param list<string> $paths где эти записи стоят в шаблоне
     * @return array<int, array<string, mixed>>
     */
    public static function values(string $kind, array $ids, SourceContext $context, array $paths): array
    {
        $result = [];
        foreach ($ids ? self::named($kind, $context, $paths) : [] as [$source, $fields]) {
            foreach ($source->values($ids, $fields, $context) as $id => $row) {
                $result[$id] = ($result[$id] ?? []) + array_intersect_key($row, array_flip($fields));
            }
        }

        return $result;
    }

    /** @param list<string> $paths @return list<string>|null */
    public static function tags(string $kind, SourceContext $context, array $paths): ?array
    {
        $tags = [];
        foreach (self::named($kind, $context, $paths) as [$source, $fields]) {
            $more = $source->tags($fields, $context);
            if ($more === null) {
                return null;
            }
            array_push($tags, ...$more);
        }

        return $tags;
    }

    /** Источники, чьи поля назвал шаблон. @return list<array{0: FieldSource, 1: list<string>}> */
    private static function named(string $kind, SourceContext $context, array $paths): array
    {
        $result = [];
        foreach (self::sources($kind) as $source) {
            $fields = array_values(array_filter(array_diff($source::names(), self::OWN), fn ($field) => (bool) array_filter($paths, fn ($path) => $context->uses(ContentRecords::join($path, $field)))));
            $fields = $fields ? array_values(array_intersect($fields, array_keys($source->fields($context)))) : [];
            $fields and $result[] = [$source, $fields];
        }

        return $result;
    }

    /** @return list<FieldSource> */
    private static function sources(string $kind): array
    {
        return array_map(fn ($config) => \Yii::createObject($config), array_values(array_filter(\Yii::$app->params['siteBlocks']['fields'][$kind] ?? [])));
    }
}
