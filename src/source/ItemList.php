<?php
namespace skeeks\siteblocks\source;

final class ItemList
{
    /**
     * @param list<array<string, mixed>> $items по описанию type(): строки, числа, массивы — объектов быть не может
     * @param list<string> $origins откуда элемент, для data-sx-item: «content_element:90» или только вид записи
     * @param int|null $until когда список изменится сам (следующая публикация), метка времени
     */
    public function __construct(
        public readonly array $items,
        public readonly array $origins = [],
        public readonly ?int $until = null,
    ) {}
}
