<?php
namespace skeeks\siteblocks\source;

use skeeks\cms\models\StorageFile;
use skeeks\cms\relatedProperties\PropertyType;
use skeeks\cms\relatedProperties\userPropertyTypes\UserPropertyTypeComboText;
use skeeks\cms\relatedProperties\userPropertyTypes\UserPropertyTypeDate;
use skeeks\cms\relatedProperties\userPropertyTypes\UserPropertyTypeSelectFile;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Дополнительные поля записей и разделов: item.props.<код>. Вид поля берётся из его настройки, поэтому поле,
 * созданное сегодня, работает в шаблоне без кода. Значения всего списка читаются одним запросом.
 *
 * Поля-ссылки на записи и разделы не описаны: их нет в шаблоне, пока нет связей (Ш2-2б).
 */
final class Properties
{
    private const MANY = 100;

    /** @param array<string, array{ids: list<int>, kind: string, multiple: bool, name: string}> $fields код => поле */
    private function __construct(
        private readonly string $valueTable,
        private readonly string $enumTable,
        private readonly array $fields,
    ) {}

    /** Поля вида содержимого, а без него — все поля записей этого сайта. */
    public static function content(int $siteId, ?int $contentId, SourceContext $context): self
    {
        $fields = $context->cache->remember(['props', $siteId, (int) $contentId], [DataTags::schema()], fn () => self::contentFields($siteId, $contentId));

        return new self('{{%cms_content_element_property}}', '{{%cms_content_property_enum}}', $fields);
    }

    private static function contentFields(int $siteId, ?int $contentId): array
    {
        $query = (new Query)->select(['p.id', 'p.code', 'p.name', 'p.property_type', 'p.component', 'p.is_multiple', 'p.cms_site_id'])
            ->from(['p' => '{{%cms_content_property}}'])->andWhere(['p.is_active' => 1])
            ->andWhere(['or', ['p.cms_site_id' => null], ['p.cms_site_id' => $siteId]])
            // Поле сайта важнее общего с тем же кодом.
            ->orderBy(['p.cms_site_id' => SORT_DESC, 'p.priority' => SORT_ASC, 'p.id' => SORT_ASC]);
        if ($contentId !== null) {
            $query->andWhere(['p.id' => (new Query)->select('cms_content_property_id')->from('{{%cms_content_property2content}}')->where(['cms_content_id' => $contentId])]);
        }

        return self::fields($query->all(\Yii::$app->db), false);
    }

    /** Поля разделов всех типов: в одном списке бывают разделы разных типов. */
    public static function tree(SourceContext $context): self
    {
        $fields = $context->cache->remember(['tree-props'], [DataTags::schema()], fn () => self::fields((new Query)->select(['id', 'code', 'name', 'property_type', 'component', 'is_multiple'])->from('{{%cms_tree_type_property}}')
            ->andWhere(['is_active' => 1])->orderBy(['priority' => SORT_ASC, 'id' => SORT_ASC])->all(\Yii::$app->db), true));

        return new self('{{%cms_tree_property}}', '{{%cms_tree_type_property_enum}}', $fields);
    }

    private static function fields(array $rows, bool $together): array
    {
        $fields = $mixed = [];
        foreach ($rows as $row) {
            $code = (string) $row['code'];
            $kind = self::kind((string) $row['property_type'], (string) $row['component']);
            if ($kind === null || !preg_match('~^[a-zA-Z]\w*$~D', $code)) {
                continue;
            }
            $known = $fields[$code] ?? null;
            if ($known === null) {
                $fields[$code] = ['ids' => [(int) $row['id']], 'kind' => $kind, 'multiple' => (bool) $row['is_multiple'], 'name' => (string) $row['name']];
            } elseif ($together && $known['kind'] === $kind && $known['multiple'] === (bool) $row['is_multiple']) {
                $fields[$code]['ids'][] = (int) $row['id'];
            } elseif ($together) {
                // Один код, разный смысл у разных типов разделов: поле, которое значит то одно, то другое, в шаблон не идёт.
                $mixed[$code] = true;
            }
        }

        return array_diff_key($fields, $mixed);
    }

    private static function kind(string $type, string $component): ?string
    {
        $component = ltrim($component, '\\');

        return match (true) {
            is_a($component, UserPropertyTypeDate::class, true) => 'date',
            is_a($component, UserPropertyTypeComboText::class, true) => 'html',
            is_a($component, UserPropertyTypeSelectFile::class, true) => 'url',
            is_a($component, 'skeeks\cms\ya\map\related\YaMap', true) => 'point',
            default => match ($type) {
                PropertyType::CODE_STRING => 'string',
                PropertyType::CODE_NUMBER => 'number',
                PropertyType::CODE_LIST => 'enum',
                PropertyType::CODE_BOOL => 'bool',
                PropertyType::CODE_STORAGE_FILE => 'file',
                default => null,
            },
        };
    }

    public function type(): Type
    {
        $types = [];
        foreach ($this->fields as $code => $field) {
            $type = match ($field['kind']) {
                'string', 'enum' => Type::string(),
                'html' => Type::html(),
                'url' => Type::url(),
                'date' => Type::date(),
                'number' => Type::float(),
                'bool' => Type::bool(),
                'point' => Type::object('point', ['lat' => Type::float(), 'lng' => Type::float()]),
                'file' => Type::object('file', ['name' => Type::string(), 'url' => Type::url(), 'size' => Type::int(), 'ext' => Type::string(), 'image' => Type::image()]),
            };
            $types[$code] = ($field['multiple'] ? Type::list($type) : $type)->about($field['name']);
        }

        return Type::object('props', $types)->about('Дополнительные поля');
    }

    /** @return array<int, array<string, mixed>> запись => код => значение */
    public function values(array $ownerIds, SourceContext $context, string $prefix = 'props'): array
    {
        $codes = [];
        foreach ($this->fields as $code => $field) {
            if ($context->uses("$prefix.$code")) {
                $codes += array_fill_keys($field['ids'], $code);
            }
        }
        if (!$codes || !$ownerIds) {
            return [];
        }
        $rows = (new Query)->select(['element_id', 'property_id', 'value'])->from($this->valueTable)
            ->andWhere(['element_id' => $ownerIds, 'property_id' => array_keys($codes)])->orderBy(['id' => SORT_ASC])->limit(20000)->all(\Yii::$app->db);

        $enumIds = $fileIds = [];
        foreach ($rows as $row) {
            $kind = $this->fields[$codes[$row['property_id']]]['kind'];
            if ($kind === 'enum') {
                $enumIds[(int) $row['value']] = true;
            } elseif ($kind === 'file') {
                $fileIds[(int) $row['value']] = true;
            }
        }
        $enums = $enumIds ? (new Query)->select(['value', 'id'])->from($this->enumTable)->andWhere(['id' => array_keys($enumIds)])->indexBy('id')->column(\Yii::$app->db) : [];
        $files = Files::load(array_keys($fileIds));

        $result = [];
        foreach ($rows as $row) {
            $code = $codes[$row['property_id']];
            $field = $this->fields[$code];
            $value = $this->value($field['kind'], (string) $row['value'], $enums, $files, $context);
            if ($value === null) {
                continue;
            }
            if (!$field['multiple']) {
                $result[$row['element_id']][$code] ??= $value;
            } elseif (count($result[$row['element_id']][$code] ?? []) < self::MANY) {
                $result[$row['element_id']][$code][] = $value;
            } else {
                $context->notice('limit.values', "В поле «{$code}» больше ".self::MANY.' значений, остальные не выведены');
            }
        }

        return $result;
    }

    /** @param array<int, StorageFile> $files */
    private function value(string $kind, string $value, array $enums, array $files, SourceContext $context): mixed
    {
        switch ($kind) {
            case 'html':
                return $context->html($value);
            case 'date':
                return ctype_digit($value) ? (int) $value : (strtotime($value) ?: null);
            case 'number':
                return is_numeric($value) ? (float) $value : null;
            case 'bool':
                return (bool) $value;
            case 'enum':
                return $enums[(int) $value] ?? null;
            case 'point':
                return preg_match('~^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$~D', $value, $m) ? ['lat' => (float) $m[1], 'lng' => (float) $m[2]] : null;
            case 'file':
                $file = $files[(int) $value] ?? null;
                if (!$file) {
                    return null;
                }
                $name = (string) ($file->name ?: $file->original_name);

                return ['name' => $name, 'url' => (string) $file->src, 'size' => (int) $file->size, 'ext' => (string) $file->extension,
                    'image' => $file->isImage() ? $context->image($file, $name) : null];
        }

        return $value;
    }

    /**
     * Отбор по значению поля: filter-city="Химки|Тверь".
     *
     * @param string $name код, каким он пришёл из HTML: имена атрибутов браузер и разборщик приводят к строчным
     * @param list<string> $values
     */
    public function filter(ActiveQuery $query, string $owner, string $name, array $values): void
    {
        $codes = array_values(array_filter(array_keys($this->fields), fn ($code) => strcasecmp($code, $name) === 0));
        if (count($codes) !== 1) {
            throw new BlockError('param.filter', $codes ? "Полей с кодом $name несколько: они различаются только регистром" : "Поля $name для отбора нет, есть: ".implode(', ', array_keys($this->fields)));
        }
        $field = $this->fields[$codes[0]];
        $found = (new Query)->select('element_id')->from($this->valueTable)->andWhere(['property_id' => $field['ids']]);
        switch ($field['kind']) {
            case 'string':
                $found->andWhere(['value_string' => array_map(fn ($value) => mb_substr($value, 0, 255), $values)]);
                break;
            case 'number':
                if (array_filter($values, fn ($value) => !is_numeric($value))) {
                    throw new BlockError('param.value', "Параметр filter-$name: ожидается число");
                }
                $found->andWhere(['value_num' => array_map('floatval', $values)]);
                break;
            case 'enum':
                $found->andWhere(['value_enum' => (new Query)->select('id')->from($this->enumTable)->andWhere(['property_id' => $field['ids']])
                    ->andWhere(['or', ['code' => $values], ['value' => $values]])]);
                break;
            case 'bool':
                $yes = Param::bool('', true)->parse("filter-$name", $values[0]);
                $found->andWhere(['value_bool' => 1]);
                if (!$yes) { // «нет» в базе не хранится
                    $query->andWhere(['not in', $owner, $found]);

                    return;
                }
                break;
            default:
                throw new BlockError('param.filter', "По полю $name отбирать нельзя");
        }
        $query->andWhere([$owner => $found]);
    }
}
