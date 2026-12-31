<?php
namespace skeeks\siteblocks\template\liquid\element;

use skeeks\siteblocks\template\liquid\HtmlSamples;

/** Готовая часть страницы бренда или коллекции: {% part "catalog" %} — фильтр, порядок, число, список и его подгрузка одним куском, как на штатной странице. */
final class RecordPartTag extends PartTag
{
    public const PARTS = ['text' => [], 'breadcrumbs' => ['class' => null], 'schema' => [], 'catalog' => []];

    /** Каталог — готовые блоки со своей формой и ссылками: в абзац, ссылку и форму он не ставится. */
    public function sample(): string
    {
        return $this->part === 'catalog' ? '<div><form><input name="x"></form><a href="#">x</a></div>' : parent::sample();
    }
}
