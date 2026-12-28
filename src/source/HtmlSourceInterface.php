<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\BlockError;

/**
 * Источник, который отдаёт не записи, а готовый HTML: форма заявки. Шаблона, полей, min-items и места у него нет. Класс принадлежит
 * пакету-владельцу и подключается той же настройкой, что и обычный источник, без зависимости от этого пакета:
 *
 *   'params' => ['siteBlocks' => ['sources' => ['form' => \skeeks\modules\cms\form2\blocks\FormSource::class]]]
 *
 * Такой блок не кешируется никогда: HTML собирается для каждого посетителя заново, и стоящий в обёртке другого блока — тоже.
 */
interface HtmlSourceInterface
{
    public function title(): string;

    /** @return array<string, Param> параметры блока; type, from и until есть у всех, их не описывают */
    public function params(): array;

    /**
     * Законченный HTML, желательно с одним внешним тегом. Значения параметров и данные сайта экранирует источник.
     *
     * @param array<string, mixed> $params разобранные параметры; необязательные без умолчания отсутствуют
     * @throws BlockError показать нечего: посетитель видит запасной текст, причина уходит в журнал
     */
    public function html(array $params, SourceContext $context): string;

    /**
     * Проверка до публикации, без показа.
     *
     * @return list<array{0: string, 1: string}> советы: код и текст; публикации они не мешают
     * @throws BlockError блок с такими параметрами вывел бы запасной текст
     */
    public function check(array $params, SourceContext $context): array;

    /** Из каких тегов состоит HTML: <form></form>. По образцу до публикации видно, что форму поставили в форму. */
    public function sample(): string;

    /** Что можно поставить на этом сайте, для cms_view_source_get: только то, что вправе знать любой, кто читает шаблоны. @return array<string, mixed> */
    public function offers(SourceContext $context): array;
}
