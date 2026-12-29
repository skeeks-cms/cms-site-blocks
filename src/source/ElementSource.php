<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\ElementPlace;
use skeeks\siteblocks\template\liquid\element\ElementTag;

/**
 * Источник, у записей которого есть рабочие элементы: {% cart_button item %}. Автор шаблона выбирает место, класс и подпись, HTML и поведение — источника.
 *
 * В собранном блоке на месте элемента стоит ElementPlace, а не HTML. Элемент рисуется при каждом показе, поэтому от посетителя готовый блок не зависит, даже
 * если вид кнопки зависит: такой блок можно хранить.
 */
interface ElementSource
{
    /** @return list<class-string<ElementTag>> */
    public static function elements(): array;

    /**
     * HTML элементов одного блока, в том же порядке: по одному законченному тегу. Значения экранирует источник, скрипт подключает тоже он и при каждом показе.
     * Признак data-sx-element в тексте автора и шаблона платформа убирает: по нему скрипт отличает настоящую кнопку.
     *
     * @param list<ElementPlace> $places
     * @param string|null $preview не null — просмотр черновика: элементы видны, но ничего не меняют и посетителя не создают
     * @return list<string>
     */
    public function fill(array $places, SourceContext $context, ?string $preview): array;
}
