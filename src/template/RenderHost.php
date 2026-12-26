<?php
namespace skeeks\siteblocks\template;

/**
 * То, что умеет только платформа. Запись приходит из данных этого показа,
 * номер из шаблона сюда попасть не может.
 */
interface RenderHost
{
    /** @param array<string, mixed> $image запись картинки, какой её отдал источник */
    public function thumb(array $image, int $width, int $height): string;

    /**
     * Готовый HTML рабочего элемента (кнопка корзины).
     *
     * @param array<string, mixed> $record
     * @param array<string, string> $args
     */
    public function element(string $name, array $record, array $args): string;
}
