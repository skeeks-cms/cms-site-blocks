<?php
namespace skeeks\siteblocks\cache;

/** Состав списка и подпись его записей: лежит рядом с готовым блоком. */
final class SignedList
{
    /**
     * @param list<int> $ids
     * @param int $total сколько записей подходит всего; 0, если шаблон этого не спрашивал
     * @param int $until когда состав пора собрать заново
     * @param string|null $signature null — хранить нельзя
     */
    public function __construct(
        public readonly array $ids,
        public readonly int $total,
        public readonly int $until,
        public readonly ?string $signature,
    ) {}
}
