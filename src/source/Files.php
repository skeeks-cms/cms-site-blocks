<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\StorageFile;

/** Файлы хранилища одним запросом. */
final class Files
{
    /** @return array<int, StorageFile> */
    public static function load(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return $ids ? StorageFile::find()->andWhere(['id' => $ids])->indexBy('id')->all() : [];
    }

    /**
     * Файлы «много к одному» (фотографии записи) в штатном порядке.
     *
     * @return array<int, list<int>> запись => номера файлов
     */
    public static function linked(string $table, string $column, array $ownerIds, int $limit, SourceContext $context): array
    {
        if (!$ownerIds) {
            return [];
        }
        $rows = (new \yii\db\Query)->select(['owner' => "l.$column", 'file' => 'l.storage_file_id'])->from(['l' => $table])
            ->innerJoin(['f' => StorageFile::tableName()], 'f.id = l.storage_file_id')
            ->andWhere(["l.$column" => $ownerIds])->orderBy(['f.priority' => SORT_ASC, 'l.id' => SORT_ASC])->limit(5000)->all(\Yii::$app->db);
        $result = [];
        foreach ($rows as $row) {
            if (count($result[$row['owner']] ?? []) < $limit) {
                $result[$row['owner']][] = (int) $row['file'];
            } else {
                $context->notice('limit.images', "У записи больше $limit фотографий, остальные не выведены");
            }
        }

        return $result;
    }
}
