<?php
namespace skeeks\siteblocks\more;

/** Ответ на «Показать ещё»: карточки и то, чем дополнить кнопки выбора и карту. */
final class Portion
{
    /**
     * @param int $count сколько карточек в порции
     * @param array{choices?: list<array>, map?: list<array>} $added
     */
    public function __construct(public readonly string $html = '', public readonly int $count = 0, public readonly bool $isMore = false, public readonly array $added = []) {}
}
