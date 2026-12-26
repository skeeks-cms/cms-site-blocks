<?php
namespace skeeks\siteblocks\template\liquid;

/** Чтение внутренних полей узлов движка. Поле переименовали — ошибка, а не пропуск проверки. */
final class Peek
{
    public static function at(object $node, string $property): mixed
    {
        if (!property_exists($node, $property)) {
            throw new \LogicException(get_class($node)." больше не имеет поля $property: обёртку нужно пересмотреть");
        }

        return (function () use ($property) {
            return $this->$property;
        })->call($node);
    }
}
