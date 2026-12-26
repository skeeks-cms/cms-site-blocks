<?php
namespace skeeks\siteblocks\template;

/** Фрагменты текущего сайта. Чужой или отсутствующий код — null. */
interface FragmentSource
{
    public function find(string $code): ?Template;
}
