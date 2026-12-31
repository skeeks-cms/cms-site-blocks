<?php
namespace skeeks\siteblocks\source;

use yii\db\ActiveRecord;

/**
 * Источник, карточкой которого можно заменить штатную в списках темы: каталог, поиск, избранное (SiteBlocks::listCards(), место list).
 * Какие записи показать, уже решил список: отбора здесь нет, даже если в блок запись не попала бы.
 */
interface RecordSource extends ListPlaces
{
    /** @param list<ActiveRecord> $records записи списка по порядку. Прочитанное вместе с ними второй раз не читают; источник без подписи (SignedSource) читает записи заново. Отдать нужно все */
    public function loadRecords(array $records, SourceContext $context): ItemList;
}
