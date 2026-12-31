<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use yii\base\Theme;
use yii\db\ActiveRecord;

/**
 * Источник, карточкой которого можно заменить штатную в списках темы: каталог, поиск, избранное (SiteBlocks::listCards(), место list).
 * Какие записи показать, уже решил список: отбора здесь нет, даже если в блок запись не попала бы.
 */
interface RecordSource
{
    /** @param list<ActiveRecord> $records записи списка по порядку. Прочитанное вместе с ними второй раз не читают. Отдать нужно все */
    public function loadRecords(array $records, SourceContext $context): ItemList;

    /**
     * Где назначенная карточка не подействует: списки выводит файл проекта или другая тема.
     *
     * @param Theme|null $theme тема, с которой посетитель видит страницы сайта: в админке и в API текущая тема другая
     * @return array{off: string|null, partly: list<string>} off — не подействует нигде
     */
    public function listWarnings(?Theme $theme): array;

    /**
     * Страницы, на которых видны списки: их предлагают посмотреть до публикации.
     *
     * @param CmsTree|null $section карточка назначается только этому разделу с подразделами
     * @return list<array{why: string, object: string|null, id: int|null, name: string|null, url: string}>
     */
    public function listPages(SourceContext $context, ?CmsTree $section): array;
}
