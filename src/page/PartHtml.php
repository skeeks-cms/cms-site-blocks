<?php
namespace skeeks\siteblocks\page;

/** Готовая часть обёртки в собранном блоке. В кеше лежит она, а не её HTML среди чужого: подключить скрипт и решить, есть ли карта, нужно при каждом показе. */
final class PartHtml
{
    public function __construct(public readonly string $name, public readonly string $html) {}
}
