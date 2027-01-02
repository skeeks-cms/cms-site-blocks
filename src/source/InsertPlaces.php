<?php
namespace skeeks\siteblocks\source;

use yii\base\Theme;
use yii\db\ActiveRecord;

/**
 * Где на штатных страницах ставятся вставки и что значат их условия. Класс принадлежит пакету, чья тема выводит эти страницы: params['siteBlocks']['insertPlaces'].
 * Сроки from и until и порядок вставок решает SiteBlocks, об остальном отвечает этот класс.
 *
 * Условие — имя => список значений, подходит любое; условия действуют все вместе.
 */
interface InsertPlaces
{
    /**
     * source — источник, чью запись видит шаблон в item, пусто — записи нет; when — какие условия бывают, кроме from и until; isReloaded — место перерисовывается запросом
     * Pjax; isGrid — место внутри сетки карточек: у вставки есть номер карточки, после которой она стоит.
     *
     * @return array<string, array{title: string, source: string, when: list<string>, isReloaded?: bool, isGrid?: bool}>
     */
    public function insertPlaces(): array;

    /**
     * Условия, как их написал автор, — в том виде, в каком они хранятся: записи номерами, чтобы смена кода условие не ломала. Неизвестное — BlockError.
     *
     * @param array<string, list<string>> $when
     * @return array<string, list<string|int>>
     */
    public function storedWhen(array $when, SourceContext $context): array;

    /**
     * Обратно в коды, для ответа API.
     *
     * @param array<string, list<string|int>> $when
     * @return array{0: array<string, string>, 1: string|null} условия и почему вставка не покажется никогда: запись удалили, поля больше нет
     */
    public function writtenWhen(array $when, SourceContext $context): array;

    /** Показывать ли на открытой странице. @param array<string, list<string|int>> $when @param ActiveRecord|null $record запись, чья это страница, если место её знает */
    public function isInsertOpen(array $when, ?ActiveRecord $record, SourceContext $context): bool;

    /** Запись по номеру, такая же, какую даёт месту страница: просмотр через API. @param string $source код источника из insertPlaces() */
    public function insertRecord(string $source, int $id): ?ActiveRecord;

    /** Где место не сработает: страницу выводит файл проекта или другая тема. @return array{off: string|null, partly: list<string>} */
    public function insertWarnings(string $place, ?Theme $theme): array;

    /**
     * Страницы, на которых вставку видно.
     *
     * @param array<string, list<string|int>> $when
     * @return list<array{why: string, object: string|null, id: int|null, name: string|null, url: string}>
     */
    public function insertPages(string $place, array $when, SourceContext $context): array;
}
