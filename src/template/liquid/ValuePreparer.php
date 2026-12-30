<?php
namespace skeeks\siteblocks\template\liquid;

use skeeks\siteblocks\SiteTime;
use skeeks\siteblocks\template\TemplateError;
use skeeks\siteblocks\template\Type;

/**
 * Данные источника => то, что видит шаблон. Проходят только описанные поля; лишнее, в том числе
 * закупочная цена, отбрасывается. Пустая строка становится пустым значением: в Liquid она истинна.
 */
final class ValuePreparer
{
    public function __construct(private readonly Scope $scope, private readonly int $maxLinks) {}

    /** @param array<string, Type> $types */
    public function all(array $types, array $data): array
    {
        $result = [];
        foreach ($types as $name => $type) {
            $result[$name] = $this->one($type, $data[$name] ?? null, 0, $name);
        }

        return $result;
    }

    private function one(Type $type, mixed $value, int $links, string $path): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_object($value) || is_resource($value)) {
            throw new TemplateError('data.type', "Источник отдал объект в поле $path, допустимы строки, числа и массивы");
        }
        switch ($type->kind) {
            case 'list':
                $result = [];
                foreach ($this->arrayOf($value, $path) as $item) {
                    $item = $this->one($type->item, $item, $links, $path.'[]');
                    if ($item !== null) {
                        $result[] = $item;
                    }
                }

                return $result;

            case 'object':
            case 'image':
                $links += $type->link ? 1 : 0;
                if ($links > $this->maxLinks) {
                    return null;
                }
                $value = $this->arrayOf($value, $path);
                $result = [];
                foreach ($type->fields() as $name => $field) {
                    $result[$name] = isset($value[$name]) ? $this->one($field, $value[$name], $links, "$path.$name") : null;
                }
                $result[Scope::REF] = $this->scope->remember($type->name, $value);

                return $result;
        }
        if (is_array($value)) {
            throw new TemplateError('data.type', "Источник отдал список в поле $path");
        }

        return match ($type->kind) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => (bool) $value,
            'html' => new HtmlValue(mb_scrub((string) $value, 'UTF-8')),
            'markup' => new HtmlValue((string) $value, true),
            'date' => is_int($value) ? SiteTime::format($value, 'Y-m-d\TH:i:sP') : (string) $value,
            default => (string) $value,
        };
    }

    private function arrayOf(mixed $value, string $path): array
    {
        return is_array($value) ? $value : throw new TemplateError('data.type', "Источник отдал не список и не запись в поле $path");
    }
}
