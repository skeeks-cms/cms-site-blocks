<?php
namespace skeeks\siteblocks\source;

/** Виды полей-ссылок от других пакетов: params['siteBlocks']['links'][вид поля]. LinkSource */
final class MoreLinks
{
    /** Подключён ли этот вид поля: возвращает его имя в настройке, оно же хранится в описании поля. */
    public static function find(string $component): ?string
    {
        foreach (self::config() as $class => $config) {
            if (is_a($component, (string) $class, true)) {
                return (string) $class;
            }
        }

        return null;
    }

    /** Источник; null — пакет сняли, а описание поля ещё в кеше: поле тогда пустое. */
    public static function source(string $class): ?LinkSource
    {
        $config = self::config()[$class] ?? null;

        return $config ? \Yii::createObject($config) : null;
    }

    /** Состав подключённых видов: описания полей хранятся отдельно для каждого. @return list<string> */
    public static function names(): array
    {
        return array_map('strval', array_keys(self::config()));
    }

    /** Что открыто на этой странице у других пакетов: для ключа блока с filter-…="current". */
    public static function page(SourceContext $context): string
    {
        $open = [];
        foreach (self::names() as $class) {
            $id = self::source($class)?->current($context);
            $id and $open[] = "$class:$id";
        }

        return implode(',', $open);
    }

    private static function config(): array
    {
        return array_filter(\Yii::$app->params['siteBlocks']['links'] ?? []);
    }
}
