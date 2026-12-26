<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\DataTags;
use yii\db\Query;

/** Виды содержимого. Нужны при каждом показе, даже из кеша, поэтому лежат в нём сами. */
final class ContentTypes
{
    /** @return array{id: int, code: string, active: bool, restricted: bool, page: bool, filterType: int} */
    public static function get(string $ref, SourceContext $context): array
    {
        $all = $context->cache->remember(['content-types'], [DataTags::schema()], function () {
            $result = [];
            foreach ((new Query)->from('{{%cms_content}}')->orderBy('id')->all(\Yii::$app->db) as $row) {
                $result[] = [
                    'id' => (int) $row['id'], 'code' => (string) $row['code'], 'active' => (bool) $row['is_active'],
                    'restricted' => (bool) $row['is_access_check_element'], 'page' => (bool) $row['is_have_page'],
                    'filterType' => (int) ($row['saved_filter_tree_type_id'] ?? 0),
                ];
            }

            return $result;
        });
        $found = null;
        foreach ($all as $row) {
            if (strcasecmp($row['code'], $ref) === 0) {
                $found = $row;
                break;
            }
            if ((string) $row['id'] === $ref) {
                $found = $row;
            }
        }
        if (!$found || !$found['active']) {
            throw new BlockError('content.unknown', "Вида содержимого «{$ref}» нет или он выключен, есть: "
                .implode(', ', array_column(array_filter($all, fn ($row) => $row['active']), 'code')));
        }

        return $found;
    }
}
