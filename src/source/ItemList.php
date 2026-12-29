<?php
namespace skeeks\siteblocks\source;

final class ItemList
{
    /**
     * @param list<array<string, mixed>> $items по описанию type(): строки, числа, массивы — объектов быть не может
     * @param list<string> $origins откуда элемент, для data-sx-item: «content_element:90» или только вид записи
     * @param int|null $until когда список изменится сам (следующая публикация), метка времени
     * @param list<array{question: string, answers: list<string>}> $questions для разметки FAQPage, по одному на элемент: вопрос
     *     текстом и поля с ответом — HTML, каким он ушёл в шаблон. В разметку попадёт тот ответ, который есть на странице
     * @param array<int, string> $covers элемент => HTML, который платформа кладёт поверх него: штатное закрытие товара 18+. Карточку автора он не меняет,
     *     снять его из шаблона нельзя. Список, у которого закрытие зависит от посетителя, источник хранить не даёт
     */
    public function __construct(
        public readonly array $items,
        public readonly array $origins = [],
        public readonly ?int $until = null,
        public readonly array $questions = [],
        public readonly array $covers = [],
    ) {}
}
