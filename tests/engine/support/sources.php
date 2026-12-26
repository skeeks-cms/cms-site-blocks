<?php
// Описания полей для испытаний движка на снимках настоящих данных.
use skeeks\siteblocks\template\{Template, Type};

final class Sources
{
    public static function articleType(): Type
    {
        return Type::object('content', fn () => [
            'name' => Type::string(), 'url' => Type::url(), 'date' => Type::date(), 'intro' => Type::html(), 'image' => Type::image(),
            'section' => Type::link('section', ['name' => Type::string(), 'url' => Type::url()]),
        ]);
    }

    public static function menuType(): Type
    {
        return Type::object('menu', fn () => ['name' => Type::string(), 'url' => Type::url(), 'active' => Type::bool(), 'open' => Type::bool(), 'items' => Type::list(self::menuType())]);
    }

    public static function template(string $name): Template
    {
        $params = match ($name) {
            'articles' => ['items' => Type::list(self::articleType())],
            'menu' => ['items' => Type::list(self::menuType())],
            'menu-item' => ['item' => self::menuType()],
        };

        return new Template($name, str_replace("\r", '', file_get_contents(__DIR__."/../templates/$name.liquid")), $params);
    }
}
