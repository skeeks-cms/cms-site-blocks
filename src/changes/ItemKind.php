<?php
namespace skeeks\siteblocks\changes;

use skeeks\siteblocks\models\CmsSiteChangeSetItem;
use skeeks\siteblocks\preview\Drafts;
use yii\db\ActiveRecord;

/**
 * Вид предмета набора. Новый вид — новый класс в ChangeSets::kinds(), таблицы не меняются.
 *
 * publish() и revert() вызываются внутри общей транзакции, когда замки уже взяты; кеш и файлы они не трогают.
 */
interface ItemKind
{
    /** Право на предмет. @param string $action read или write */
    public function right(CmsSiteChangeSetItem $item, string $action): string;

    /** «раздел «О компании» (#12), description_full» */
    public function title(CmsSiteChangeSetItem $item): string;

    /** Что это, для API. */
    public function describe(CmsSiteChangeSetItem $item): array;

    /** Записи, чью историю текстов изменит публикация: их замки держатся до конца транзакции. @return list<ActiveRecord> */
    public function records(CmsSiteChangeSetItem $item): array;

    /** Состояние на сайте сейчас; у того, чего уже нет, — ChangeError('gone'). */
    public function state(CmsSiteChangeSetItem $item): string;

    /** Сайт с начала черновика не менялся. */
    public function isBase(CmsSiteChangeSetItem $item): bool;

    /** На сайте уже то, что в черновике. */
    public function isDraft(CmsSiteChangeSetItem $item): bool;

    /** Кто и когда менял это на сайте последним; пусто — неизвестно. */
    public function author(CmsSiteChangeSetItem $item): string;

    /** Публикует черновик и записывает before_id и after_id. */
    public function publish(CmsSiteChangeSetItem $item): void;

    /** Что меняли на сайте после публикации набора. @return list<string> */
    public function later(CmsSiteChangeSetItem $item): array;

    /** На сайте уже то, что было до публикации. */
    public function isReturned(CmsSiteChangeSetItem $item): bool;

    public function revert(CmsSiteChangeSetItem $item): void;

    /** @return array{published: array<string, string|null>, draft: array<string, string|null>} часть => текст */
    public function texts(CmsSiteChangeSetItem $item): array;

    /**
     * Скрипты, которых на сайте сейчас нет: их добавит или изменит публикация, а с $return — возврат.
     *
     * @return list<string>
     */
    public function addedScripts(CmsSiteChangeSetItem $item, bool $return = false): array;

    /** Добавляет черновик к показу страницы. */
    public function show(CmsSiteChangeSetItem $item, Drafts $drafts): void;

    /** Доверенный HTML черновика: в нём бывают блоки. @return array<string, string> поле => текст */
    public function trusted(CmsSiteChangeSetItem $item): array;

    /** Страница, на которой предмет виден: таблица и номер; null — не на одной. @return array{0: string, 1: int}|null */
    public function page(CmsSiteChangeSetItem $item): ?array;
}
