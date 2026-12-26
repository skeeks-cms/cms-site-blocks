<?php
namespace skeeks\siteblocks\cache;

use yii\caching\TagDependency;

/**
 * Метки читаются один раз — до загрузки данных, а не при записи в кеш. Иначе правка, сохранённая между чтением базы
 * и записью в кеш, осталась бы незамеченной до конца срока.
 */
final class FixedTagDependency extends TagDependency
{
    public function evaluateDependency($cache): void
    {
        if ($this->data === null) {
            parent::evaluateDependency($cache);
        }
    }
}
