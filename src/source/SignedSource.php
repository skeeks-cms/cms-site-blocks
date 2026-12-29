<?php
namespace skeeks\siteblocks\source;

/**
 * Источник, данные которого меняются мимо моделей: обменом, прямым запросом, из консоли. Метками такую правку не заметить, поэтому готовый блок хранится
 * вместе с номерами записей и подписью — содержимым всего, от чего зависит вид этих записей. Подпись сверяется при каждом показе: разошлась — блок собирается заново.
 *
 * Что бывает у посетителей разным, источник кладёт в CacheRule::$variant. Не может ответить точно — cache() отвечает null, и блок считается без хранения.
 *
 * Порядок показа: ids() — signature() — visible() — loadIds(). Подпись снята до загрузки, поэтому изменение посреди сборки увидит следующий показ.
 */
interface SignedSource
{
    /** @return list<int> записи блока по порядку: состав списка. Хранится не дольше SiteBlocks::$listDuration */
    public function ids(array $params, SourceContext $context): array;

    /**
     * Какие из этих записей подходят под параметры блока сейчас, в том же порядке. Условие — то же, что у ids(): запись, которая из списка выпала,
     * меняет подпись, и по этому ответу список собирается заново. Вернуть можно и весь нынешний список, если собрать его дёшево.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    public function visible(array $ids, array $params, SourceContext $context): array;

    /**
     * Содержимое, а не дата изменения: её обмен может и не тронуть. Подписывать то, что прочтёт расчёт: если он берёт данные из памяти или из своего
     * кеша, — их же. Иначе старый расчёт ляжет под новую подпись.
     *
     * @param list<int> $ids
     * @return string|null null — эти записи хранить нельзя, причина — SourceContext::live()
     */
    public function signature(array $ids, array $params, SourceContext $context): ?string;

    /** @param list<int> $ids то же, что load(), для готового состава */
    public function loadIds(array $ids, array $params, SourceContext $context): ItemList;
}
