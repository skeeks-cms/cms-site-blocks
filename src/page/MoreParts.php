<?php
namespace skeeks\siteblocks\page;

use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\template\liquid\element\AreaPartTag;

/** Части шапки и подвала от других пакетов: params['siteBlocks']['parts']. PartSource */
final class MoreParts
{
    /** @return array<string, array{about: string, args: array, sample: string, class: class-string<PartSource>}> */
    public static function all(): array
    {
        $parts = [];
        if (!class_exists(\Yii::class, false) || !\Yii::$app) { // движок шаблонов работает и без сайта
            return $parts;
        }
        foreach (array_filter(\Yii::$app->params['siteBlocks']['parts'] ?? []) as $class) {
            if (is_string($class) && is_a($class, PartSource::class, true)) {
                $parts += array_map(fn ($part) => $part + ['class' => $class], array_diff_key($class::parts(), AreaPartTag::PARTS));
            }
        }

        return $parts;
    }

    /** @return array<string, array> имя => параметры */
    public static function args(): array
    {
        return array_map(fn ($part) => $part['args'], self::all());
    }

    public static function problem(string $name, array $args, SourceContext $context): ?string
    {
        $part = self::all()[$name] ?? null;

        return $part ? self::source($part['class'])->problem($name, $args, $context) : null;
    }

    /** Сбой чужого пакета шапку не роняет: без корзины она лучше, чем шапка темы вместо своей. */
    public static function html(string $name, array $args, SourceContext $context, bool $isPreview): string
    {
        $part = self::all()[$name] ?? null;
        if (!$part) {
            $context->notice("part.$name", "Часть «{$name}» ничего не выводит: пакета, который её даёт, на сайте больше нет");

            return '';
        }
        try {
            return self::source($part['class'])->html($name, $args, $context, $isPreview);
        } catch (\Throwable $error) {
            $context->notice("part.$name", "Часть «{$name}» не выведена: ".get_class($error).': '.$error->getMessage());

            return '';
        }
    }

    private static function source(string $class): PartSource
    {
        return \Yii::createObject($class);
    }
}
