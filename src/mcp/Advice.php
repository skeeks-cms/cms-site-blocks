<?php
namespace skeeks\siteblocks\mcp;

/** Что делать с ошибкой шаблона: тому, кто видит такой шаблон впервые, одного названия ошибки мало. */
final class Advice
{
    private const TEXTS = [
        'html.tag' => 'Уберите тег. CSS кладётся в часть css шаблона, видео и карты — на страницу вокруг блока, а на своей странице записи, бренда или коллекции — в её полное описание: его выводит {% part "text" %}.',
        'html.handler' => 'Уберите атрибут: действие вешается скриптом, а не атрибутом.',
        'element.record' => 'Кнопке передают запись целиком: {% тег item %}, а не её номер. Какой записи нужен тег — в cms_view_source_get, elements.',
        'element.button' => 'Поставьте готовый тег: какие есть — в cms_view_source_get, elements.',
        'element.nested' => 'Закройте </a> до кнопки: ссылкой делают название и фото, а не всю карточку.',
        'element.argument' => 'class — имена классов, label — подпись до 200 байт.',
        'html.url' => 'Адрес начинается с https:, http:, mailto:, tel: или с «/».',
        'html.branches' => 'Закройте тег и кавычки в той же ветви if или for, где открыли.',
        'html.syntax' => 'Допишите тег целиком: имя, пробелы между атрибутами, кавычки, «>».',
        'html.place' => 'Перенесите тег шаблона из атрибута в текст между тегами HTML.',
        'html.comment' => 'Для заметок есть {% comment %}…{% endcomment %}.',
        'output.style' => 'Заведите класс и опишите его в части css.',
        'output.unquoted' => 'Поставьте кавычки: class="{{ item.code }}".',
        'output.url' => 'Выводите адрес целиком: href="{{ item.url }}". Свой текст можно дописать после «/», «?» или «#».',
        'output.raw' => 'raw — только между тегами: <div>{{ item.text | raw }}</div>.',
        'output.type' => 'Выведите поле этого значения, например item.image.src, или пройдите список циклом for.',
        'field.unknown' => 'Имена полей — в cms_view_source_get; у записей передайте with, например {"content": "news"}.',
        'field.depth' => 'Дальше двух связей данные не загружаются: выведите поле ближе.',
        'filter.unknown' => 'Все функции — в cms_view_source_get, functions.',
        'filter.raw' => 'raw нужен только полям с видом HTML, остальное выводится без него.',
        'filter.thumb' => 'Пример: {{ item.image | thumb: 600, 400, "crop", "top" }}.',
        'fragment.unknown' => 'Создайте фрагмент через cms_view_draft_save с purpose=fragment. Черновик фрагмента виден, если передать change_set_id.',
        'fragment.param' => 'Параметры фрагмента показывает cms_view_get, поле params.',
        'fragment.block' => 'Поставьте блок в шаблоне, а во фрагмент передайте готовые значения.',
        'view.items' => 'Добавьте в обёртку {{ items }}: на этом месте встанут элементы. Нужно одно число — {{ total }}, тогда вид элемента не нужен.',
        'view.item' => 'Заполните часть item: это вид одного элемента.',
        'view.unknown' => 'Проверьте код шаблона в cms_view_list.',
        'view.draft' => 'Опубликуйте шаблон или положите его в тот же набор изменений.',
        'param.unknown' => 'Параметры блока — в cms_view_source_get, params.',
        'param.value' => 'Возможные значения — в cms_view_source_get, params.',
        'block.dynamic' => 'Впишите значение прямо: параметры блока внутри шаблона не вычисляются.',
        'css.import' => 'Впишите стили сюда: чужой файл не подключается.',
        'js.html' => 'Разбейте строку: "<" + "/script".',
        'css.url' => 'Картинка — из /uploads/ этого сайта или data: в base64 (data:image/svg+xml;base64,…).',
        'part.unknown' => 'Готовые части страницы записи — в cms_view_source_get с source=content, page.parts; обёртки блока — там же, wrapper_parts; шапки и подвала — в cms_view_source_list, areas.parts.',
        'part.field' => 'Поля и их виды — в cms_view_source_get с with={"content": "…"}. Точку на карте даёт поле с компонентом «Yandex карта».',
        'part.source' => 'map ставится к content, section и contacts, choices — к content и section.',
        'block.place' => 'Перенесите блок в wrapper или на страницу рядом со списком.',
        'part.argument' => 'Имя и параметры части пишутся прямо, в кавычках: {% part "breadcrumbs", class: "crumbs" %}.',
        'part.place' => 'Поставьте часть в самом шаблоне, а фрагмент — рядом.',
        'part.twice' => 'Оставьте одну. В разных ветвях условия части ставятся через else.',
        'html.open' => 'Закройте тег в самом шаблоне: незакрытый сломал бы подвал сайта.',
        'html.close' => 'Уберите лишний закрывающий тег или откройте его раньше.',
        'same.field' => 'Возьмите поле, которое есть у записи этой страницы: cms_view_source_get с with={"content": "…"}.',
        'same.kind' => 'Одинаковый код у полей разного смысла: отберите по другому полю.',
        'limit.blocks' => 'Соедините блоки: одно меню вместо нескольких, один блок контактов на все телефоны.',
        'list.item' => 'Заполните часть item: обёртка шаблона в списках магазина не участвует.',
        'list.block' => 'Уберите блок из части item. Ему место в обёртке блока или на странице.',
        'limit.template' => 'Вынесите повторяемое во фрагмент.',
    ];

    public static function for(string $code): ?string
    {
        return self::TEXTS[$code] ?? null;
    }
}
