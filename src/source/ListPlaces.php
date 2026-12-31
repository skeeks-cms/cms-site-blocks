<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\CmsTree;
use yii\base\Theme;

/**
 * Где тема выводит списки одного источника. О товарах, брендах и коллекциях отвечает сам источник, а о разделах, источнике этого пакета, — пакет, чья тема
 * выводит их карточками: params['siteBlocks']['sectionLists'].
 */
interface ListPlaces
{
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
