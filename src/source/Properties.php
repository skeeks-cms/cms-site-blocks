<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\Pcre;
use skeeks\cms\models\CmsContentElement;
use skeeks\cms\models\CmsTree;
use skeeks\cms\models\StorageFile;
use skeeks\cms\relatedProperties\PropertyType;
use skeeks\cms\relatedProperties\userPropertyTypes\UserPropertyTypeComboText;
use skeeks\cms\relatedProperties\userPropertyTypes\UserPropertyTypeDate;
use skeeks\cms\relatedProperties\userPropertyTypes\UserPropertyTypeSelectFile;
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\SiteTime;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;
use yii\db\ActiveQuery;
use yii\db\Query;

/**
 * Дополнительные поля записей и разделов: item.props.<код>. Вид поля берётся из его настройки, поэтому поле,
 * созданное сегодня, работает в шаблоне без кода. Значения всего списка читаются одним запросом.
 *
 * Поле-ссылка отдаёт поля связанной записи или раздела, до двух связей от элемента: item.props.city.props.region.name.
 * Ссылку на записи другого пакета (бренд, коллекция) читает его источник — LinkSource.
 */
final class Properties
{
    private const MANY = 100;
    /** Виды, у которых значение — номер другой записи. link — запись другого пакета, какого — target. */
    private const LINKS = ['content', 'section', 'link'];

    /** @param array<string, array{ids: list<int>, kind: string, multiple: bool, name: string, target: int|string|null}> $fields код => поле */
    private function __construct(
        private readonly string $valueTable,
        private readonly string $enumTable,
        private readonly array $fields,
        /** поля, которые на этом сайте есть к чему отнести: код => название; null — все */
        private readonly ?\Closure $own = null,
    ) {}

    /** Поля вида содержимого, а без него — все поля записей этого сайта. */
    public static function content(int $siteId, ?int $contentId, SourceContext $context): self
    {
        $fields = $context->cache->remember(['props', $siteId, (int) $contentId, MoreLinks::names()], [DataTags::schema()], fn () => self::contentFields($siteId, $contentId));

        // Вид не назван — поля берутся у всех видов установки. Называем только поля тех, чьи записи на этом сайте есть.
        $own = $contentId !== null ? null : fn () => $context->cache->remember(['props-own', $siteId], [DataTags::schema(), DataTags::contents($siteId)], fn () => self::titles((new Query)->select(['p.code', 'p.name'])
            ->from(['p' => '{{%cms_content_property}}'])->innerJoin(['l' => '{{%cms_content_property2content}}'], 'l.cms_content_property_id = p.id')->andWhere(['p.is_active' => 1])->andWhere(['or', ['p.cms_site_id' => null], ['p.cms_site_id' => $siteId]])
            ->andWhere(['l.cms_content_id' => (new Query)->select('content_id')->distinct()->from('{{%cms_content_element}}')->where(['cms_site_id' => $siteId])])
            ->orderBy(['p.cms_site_id' => SORT_DESC, 'p.priority' => SORT_ASC, 'p.id' => SORT_ASC])->all(\Yii::$app->db)));

        return new self('{{%cms_content_element_property}}', '{{%cms_content_property_enum}}', $fields, $own);
    }

    private static function contentFields(int $siteId, ?int $contentId): array
    {
        $query = (new Query)->select(['p.id', 'p.code', 'p.name', 'p.property_type', 'p.component', 'p.component_settings', 'p.is_multiple', 'p.cms_site_id'])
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
        $fields = $context->cache->remember(['tree-props', MoreLinks::names()], [DataTags::schema()], fn () => self::fields((new Query)->select(['id', 'code', 'name', 'property_type', 'component', 'component_settings', 'is_multiple'])->from('{{%cms_tree_type_property}}')
            ->andWhere(['is_active' => 1])->orderBy(['priority' => SORT_ASC, 'id' => SORT_ASC])->all(\Yii::$app->db), true));

        // У типов разделов сайта-владельца нет: называем поля тех типов, какие есть у разделов этого сайта, выключенных тоже.
        $siteId = (int) $context->site->id;
        $own = fn () => $context->cache->remember(['tree-props-own', $siteId], [DataTags::schema(), DataTags::tree($siteId)], fn () => self::titles((new Query)->select(['p.code', 'p.name'])
            ->from(['p' => '{{%cms_tree_type_property}}'])->innerJoin(['l' => '{{%cms_tree_type_property2type}}'], 'l.cms_tree_type_property_id = p.id')->andWhere(['p.is_active' => 1])
            ->andWhere(['l.cms_tree_type_id' => (new Query)->select('tree_type_id')->distinct()->from('{{%cms_tree}}')->where(['cms_site_id' => $siteId])->andWhere(['not', ['tree_type_id' => null]])])
            ->orderBy(['p.priority' => SORT_ASC, 'p.id' => SORT_ASC])->all(\Yii::$app->db)));

        return new self('{{%cms_tree_property}}', '{{%cms_tree_type_property_enum}}', $fields, $own);
    }

    /** Первое по порядку название каждого кода. @return array<string, string> */
    private static function titles(array $rows): array
    {
        $titles = [];
        foreach ($rows as $row) {
            $titles[(string) $row['code']] ??= (string) $row['name'];
        }

        return $titles;
    }

    /** Поля, которые можно назвать в ответе: код => название. Отбирать и выводить можно по любому. @return array<string, string> */
    public function listed(): array
    {
        return $this->own ? array_intersect_key(($this->own)(), $this->fields) : array_map(fn ($field) => $field['name'], $this->fields);
    }

    private static function fields(array $rows, bool $together): array
    {
        $fields = $mixed = [];
        foreach ($rows as $row) {
            $code = (string) $row['code'];
            $kind = self::kind((string) $row['property_type'], (string) $row['component']);
            if ($kind === null || !Pcre::match('~^[a-zA-Z]\w*$~D', $code)) {
                continue;
            }
            $target = match ($kind) {
                'content' => self::target((string) $row['component_settings']),
                'link' => MoreLinks::find(ltrim((string) $row['component'], '\\')),
                default => null,
            };
            $isDay = $kind === 'date' && (self::settings((string) $row['component_settings'])['type'] ?? '') === 'date';
            $known = $fields[$code] ?? null;
            if ($known === null) {
                $fields[$code] = ['ids' => [(int) $row['id']], 'kind' => $kind, 'multiple' => (bool) $row['is_multiple'], 'name' => (string) $row['name'], 'target' => $target, 'day' => $isDay];
            } elseif ($together && $known['kind'] === $kind && $known['multiple'] === (bool) $row['is_multiple'] && $known['target'] === $target && $known['day'] === $isDay) {
                $fields[$code]['ids'][] = (int) $row['id'];
            } elseif ($together) {
                // Один код, разный смысл у разных типов разделов: поле, которое значит то одно, то другое, в шаблон не идёт.
                $mixed[$code] = true;
            }
        }

        return array_diff_key($fields, $mixed);
    }

    /** Вид содержимого, на который ссылается поле; null — любой. */
    private static function target(string $settings): ?int
    {
        $data = self::settings($settings);

        return is_scalar($data['content_id'] ?? null) ? ((int) $data['content_id'] ?: null) : null;
    }

    private static function settings(string $settings): array
    {
        $data = str_starts_with($settings, '{') ? json_decode($settings, true) : @unserialize($settings, ['allowed_classes' => false]);

        return is_array($data) ? $data : [];
    }

    private static function kind(string $type, string $component): ?string
    {
        $component = ltrim($component, '\\');

        return match (true) {
            is_a($component, UserPropertyTypeDate::class, true) => 'date',
            is_a($component, UserPropertyTypeComboText::class, true) => 'html',
            is_a($component, UserPropertyTypeSelectFile::class, true) => 'url',
            is_a($component, 'skeeks\cms\ya\map\related\YaMap', true) => 'point',
            MoreLinks::find($component) !== null => 'link',
            default => match ($type) {
                PropertyType::CODE_STRING => 'string',
                PropertyType::CODE_NUMBER => 'number',
                PropertyType::CODE_LIST => 'enum',
                PropertyType::CODE_BOOL => 'bool',
                PropertyType::CODE_STORAGE_FILE => 'file',
                PropertyType::CODE_ELEMENT => 'content',
                PropertyType::CODE_TREE => 'section',
                default => null,
            },
        };
    }

    /** Поля этих видов: код => название. @param list<string> $kinds @return array<string, string> */
    public function ofKinds(array $kinds): array
    {
        return array_map(fn ($field) => $field['name'], array_filter($this->fields, fn ($field) => in_array($field['kind'], $kinds, true)));
    }

    /** @return array{kind: string, multiple: bool, name: string}|null */
    public function about(string $code): ?array
    {
        return $this->fields[$code] ?? null;
    }

    /** Варианты поля-списка в том порядке, в каком их расставили. @return list<string> */
    public function options(string $code): array
    {
        return array_map('strval', (new Query)->select('value')->from($this->enumTable)->andWhere(['property_id' => $this->fields[$code]['ids']])->orderBy(['priority' => SORT_ASC, 'id' => SORT_ASC])->column(\Yii::$app->db));
    }

    public function type(SourceContext $context): Type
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
                'content' => Type::link('content', fn () => ContentRecords::fields($context, $field['target'])),
                'section' => Type::link('section', fn () => SectionRecords::fields($context)),
                'link' => ($source = $context->linkSource($field['target'])) ? Type::link($source::name(), fn () => $source->fields($context)) : Type::string(),
                'point' => Type::object('point', ['lat' => Type::float(), 'lng' => Type::float()]),
                'file' => Type::object('file', ['name' => Type::string(), 'url' => Type::url(), 'size' => Type::int(), 'ext' => Type::string(), 'image' => Type::image()]),
            };
            $types[$code] = ($field['multiple'] ? Type::list($type) : $type)->about($field['name']);
        }

        $type = Type::object('props', $types)->about('Дополнительные поля');

        return $this->own ? $type->listed(fn () => $this->listed()) : $type;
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

        $enumIds = $fileIds = $links = $seen = [];
        foreach ($rows as $row) {
            $code = $codes[$row['property_id']];
            $kind = $this->fields[$code]['kind'];
            if (in_array($kind, self::LINKS, true)) {
                // Предел — до загрузки: 60 дилеров по 100 брендов — это уже 6 тысяч записей.
                if (($seen[$code][$row['element_id']] = ($seen[$code][$row['element_id']] ?? 0) + 1) > $context->links->perField) {
                    $context->notice('limit.links', "В поле «{$code}» больше {$context->links->perField} связей, остальные не выведены");
                } else {
                    $links[$code][(int) $row['value']] = true;
                }
                continue;
            }
            if ($kind === 'enum') {
                $enumIds[(int) $row['value']] = true;
            } elseif ($kind === 'file') {
                $fileIds[(int) $row['value']] = true;
            }
        }
        $enums = $enumIds ? (new Query)->select(['value', 'id'])->from($this->enumTable)->andWhere(['id' => array_keys($enumIds)])->indexBy('id')->column(\Yii::$app->db) : [];
        $files = Files::load(array_keys($fileIds));
        $linked = $this->linked($links, $context, $prefix);
        $seen = [];

        $result = [];
        foreach ($rows as $row) {
            $code = $codes[$row['property_id']];
            $field = $this->fields[$code];
            if (in_array($field['kind'], self::LINKS, true)) {
                if (($seen[$code][$row['element_id']] = ($seen[$code][$row['element_id']] ?? 0) + 1) > $context->links->perField) {
                    continue;
                }
                $value = $linked[$code][(int) $row['value']] ?? null;
            } else {
                $value = $this->value($field['kind'], (string) $row['value'], $enums, $files, $context, $field['day']);
            }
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

    /**
     * Связанные записи каждого поля — одной загрузкой на весь список. Недоступной посетителю записи здесь просто нет.
     *
     * @param array<string, array<int, true>> $links код поля => номера
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function linked(array $links, SourceContext $context, string $prefix): array
    {
        $result = [];
        foreach ($links as $code => $ids) {
            $ids = array_keys(array_filter($ids, fn ($id) => $id > 0, ARRAY_FILTER_USE_KEY));
            $granted = $context->links->take(count($ids));
            if ($granted < count($ids)) {
                $context->notice('limit.links', 'Связанных записей слишком много, часть не выведена: поле «'.$code.'»');
                $context->incomplete = $context->incomplete || $context->links->pageIsFull();
                $ids = array_slice($ids, 0, $granted);
            }
            $field = $this->fields[$code];
            $path = "$prefix.$code".($field['multiple'] ? '[]' : '');
            $result[$code] = match ($field['kind']) {
                'content' => ContentRecords::linked($ids, $field['target'], $context, $path),
                'section' => SectionRecords::linked($ids, $context, $path),
                'link' => $ids ? $context->linkSource($field['target'])?->rows($ids, $context, $path) ?? [] : [],
            };
        }

        return $result;
    }

    /** @return list<string>|null метки данных по связям, названным в шаблоне; null — кешировать нельзя */
    public function tags(SourceContext $context, string $prefix): ?array
    {
        $tags = [];
        foreach ($this->fields as $code => $field) {
            if (!in_array($field['kind'], self::LINKS, true) || !$context->uses("$prefix.$code")) {
                continue;
            }
            $path = "$prefix.$code".($field['multiple'] ? '[]' : '');
            $more = match ($field['kind']) {
                'content' => ContentRecords::tags($field['target'], $context, $path),
                'section' => SectionRecords::tags($context, $path),
                'link' => $this->linkTags($field, $context, $path),
            };
            if ($more === null) {
                return null;
            }
            array_push($tags, ...$more);
        }

        return $tags;
    }

    /** @return list<string>|null */
    private function linkTags(array $field, SourceContext $context, string $path): ?array
    {
        $source = $context->linkSource($field['target']);
        $rule = $source ? $source->rule($context, $path, (new Query)->select('value_enum')->distinct()->from($this->valueTable)->where(['property_id' => $field['ids']])->andWhere(['>', 'value_enum', 0])) : new CacheRule([]);
        $rule and $context->vary($rule->variant);

        return $rule?->tags;
    }

    /** @param array<int, StorageFile> $files */
    private function value(string $kind, string $value, array $enums, array $files, SourceContext $context, bool $isDay): mixed
    {
        switch ($kind) {
            case 'html':
                return $context->html($value);
            case 'date':
                return SiteTime::value($value, $isDay);
            case 'number':
                return is_numeric($value) ? (float) $value : null;
            case 'bool':
                return (bool) $value;
            case 'enum':
                return $enums[(int) $value] ?? null;
            case 'point':
                return Pcre::match('~^\s*(-?\d+(?:\.\d+)?)\s*,\s*(-?\d+(?:\.\d+)?)\s*$~D', $value, $m) ? ['lat' => (float) $m[1], 'lng' => (float) $m[2]] : null;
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

    /** @return array{0: string, 1: array}|null код и описание; имя атрибута HTML регистра не хранит */
    private function field(string $name): ?array
    {
        $codes = array_values(array_filter(array_keys($this->fields), fn ($code) => strcasecmp((string) $code, $name) === 0));

        return count($codes) === 1 ? [(string) $codes[0], $this->fields[$codes[0]]] : null;
    }

    /**
     * Можно ли отобрать эти записи по тому же полю записей другого вида. Номера сравнивают, только когда они значат одно и то же.
     *
     * @param self|null $open поля открытой записи; null — ещё неизвестно какой
     */
    public function assertSame(string $name, ?self $open): void
    {
        [$code, $field] = $this->field($name) ?? throw new BlockError('param.filter', "Поля $name для отбора нет, есть: ".implode(', ', array_keys($this->listed())));
        if (!in_array($field['kind'], ['string', 'number', 'enum', 'bool', ...self::LINKS], true)) {
            throw new BlockError('param.filter', "По полю $code отбирать нельзя");
        }
        if ($open === null) {
            return;
        }
        [, $other] = $open->field($name) ?? throw new BlockError('same.field', "filter-$name=\"same\": у открытой записи нет поля $code");
        if ($other['kind'] !== $field['kind'] || $other['target'] !== $field['target']) {
            throw new BlockError('same.kind', "filter-$name=\"same\": поле $code у открытой записи другого вида, сравнивать их нельзя");
        }
    }

    /**
     * Значения полей одной записи, готовые для отбора. Связанной записи, закрытой для посетителя, здесь нет, как если бы поле не заполнили.
     *
     * @param list<string> $names
     * @return array<string, list<string|int|float|bool>> имя => значения; пусто — поле не заполнено
     */
    public function same(int $ownerId, array $names, SourceContext $context): array
    {
        $result = $ids = [];
        foreach ($names as $name) {
            [, $field] = $this->field($name);
            $result[$name] = [];
            $ids += array_fill_keys($field['ids'], $name);
        }
        foreach ((new Query)->select(['property_id', 'value'])->from($this->valueTable)->andWhere(['element_id' => $ownerId, 'property_id' => array_keys($ids)])->orderBy(['id' => SORT_ASC])->limit(1000)->all(\Yii::$app->db) as $row) {
            $value = trim((string) $row['value']);
            if ($value !== '' && count($result[$ids[$row['property_id']]]) < self::MANY) {
                $result[$ids[$row['property_id']]][] = $value;
            }
        }
        foreach ($result as $name => $values) {
            [, $field] = $this->field((string) $name);
            $numbers = array_values(array_filter(array_map('intval', $values), fn ($id) => $id > 0));
            $values = match ($field['kind']) {
                'content' => $numbers ? ContentRecords::visible(CmsContentElement::find(), $context, $field['target'])->andWhere([CmsContentElement::tableName().'.id' => $numbers])->select(CmsContentElement::tableName().'.id')->column() : [],
                'section' => $numbers ? SectionRecords::visible($context)->andWhere([CmsTree::tableName().'.id' => $numbers])->select(CmsTree::tableName().'.id')->column() : [],
                'link' => $numbers ? $context->linkSource($field['target'])?->visible($numbers, $context) ?? [] : [],
                // У двух видов содержимого списки свои: одинаковый номер там значит разное, а название — то же самое.
                'enum' => $numbers ? (new Query)->select('value')->from($this->enumTable)->andWhere(['id' => $numbers])->column(\Yii::$app->db) : [],
                'number' => array_map('floatval', array_filter($values, 'is_numeric')),
                'bool' => [(bool) array_filter($values)], // «нет» в базе не хранится: не заполнено и есть «нет»
                default => array_map(fn ($value) => mb_substr($value, 0, 255), $values),
            };
            $values = array_values(array_unique(in_array($field['kind'], self::LINKS, true) ? array_map('intval', $values) : $values, SORT_REGULAR));
            sort($values);
            $result[$name] = $values;
        }

        return $result;
    }

    /** Отбор по значениям, прочитанным у открытой записи. */
    private function filterSame(ActiveQuery $query, string $owner, array $field, array $values): void
    {
        if (!$values) { // нечему совпадать: список без отбора показал бы всех
            $query->andWhere('0=1');

            return;
        }
        $found = (new Query)->select('element_id')->from($this->valueTable)->andWhere(['property_id' => $field['ids']]);
        if ($field['kind'] === 'bool') {
            $found->andWhere(['value_bool' => 1]);
            $query->andWhere([$values[0] ? 'in' : 'not in', $owner, $found]);

            return;
        }
        $query->andWhere([$owner => $found->andWhere(match ($field['kind']) {
            'string' => ['value_string' => $values],
            'number' => ['value_num' => $values],
            'enum' => ['value_enum' => (new Query)->select('id')->from($this->enumTable)->andWhere(['property_id' => $field['ids'], 'value' => $values])],
            default => ['value_enum' => $values],
        })]);
    }

    /**
     * Отбор по значению поля: filter-city="Химки|Тверь".
     *
     * @param string $name код, каким он пришёл из HTML: имена атрибутов браузер и разборщик приводят к строчным
     * @param list<string>|array{same: list<string|int|float|bool>} $values same — значения открытой записи
     */
    public function filter(ActiveQuery $query, string $owner, string $name, array $values, SourceContext $context): void
    {
        $codes = array_values(array_filter(array_keys($this->fields), fn ($code) => strcasecmp($code, $name) === 0));
        if (count($codes) !== 1) {
            throw new BlockError('param.filter', $codes ? "Полей с кодом $name несколько: они различаются только регистром" : "Поля $name для отбора нет, есть: ".implode(', ', array_keys($this->listed())));
        }
        $field = $this->fields[$codes[0]];
        if (isset($values['same'])) {
            $this->filterSame($query, $owner, $field, $values['same']);

            return;
        }
        if (in_array('current', $values, true) && !in_array($field['kind'], self::LINKS, true)) {
            throw new BlockError('param.filter', "Поле $name — не ссылка: current отбирает по открытой записи или разделу");
        }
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
            case 'content':
                $found->andWhere(['value_enum' => $this->elements($field['target'], $values, $name, $context)]);
                break;
            case 'section':
                $found->andWhere(['value_enum' => array_map(fn ($value) => $value === 'current'
                    ? (int) ($context->page->section?->id ?? throw new BlockError('current.missing', 'На этой странице нет открытого раздела'))
                    : (int) Sections::find($value, (int) $context->site->id)->id, $values)]);
                break;
            case 'link':
                $found->andWhere(['value_enum' => $this->named($field['target'], $values, $name, $context)]);
                break;
            default:
                throw new BlockError('param.filter', "По полю $name отбирать нельзя");
        }
        $query->andWhere([$owner => $found]);
    }

    /**
     * Есть ли записи другого пакета, названные в отборе: опечатка в коде видна до публикации. current и same зависят от страницы.
     *
     * @throws BlockError
     */
    public function assertFilter(string $name, array $values, SourceContext $context): void
    {
        [, $field] = $this->field($name) ?? [null, null];
        $values = array_values(array_diff($values, ['current', 'same']));
        if ($field && $field['kind'] === 'link' && $values) {
            $this->named($field['target'], $values, $name, $context);
        }
    }

    /**
     * Кого сейчас значат коды в отборе по записям другого пакета: бренд выключили или сменили ему код — прежний готовый блок не годится, даже если самих
     * брендов шаблон не выводит.
     *
     * @throws BlockError такой записи уже нет
     */
    public function markFilter(string $name, array $values, SourceContext $context): void
    {
        [, $field] = $this->field($name) ?? [null, null];
        $values = isset($values['same']) ? [] : array_values(array_diff($values, ['current']));
        if ($field && $field['kind'] === 'link' && $values) {
            $context->vary("$name:".implode(',', $this->named($field['target'], $values, $name, $context)));
        }
    }

    /** @return list<int> записи другого пакета */
    private function named(string $target, array $values, string $name, SourceContext $context): array
    {
        $source = $context->linkSource($target) ?? throw new BlockError('param.filter', "Поле $name заполняет пакет, которого на сайте нет");
        $refs = array_values(array_diff($values, ['current']));
        $ids = $refs ? $source->ids($refs, $context) : [];
        if ($refs !== $values) {
            $ids[] = $source->current($context) ?? throw new BlockError('current.missing', "На этой странице не открыта запись, на которую ссылается поле $name");
        }

        return $ids;
    }

    /** Записи, на которые ссылается поле: номера, коды или открытая сейчас. */
    private function elements(?int $target, array $values, string $name, SourceContext $context): array|Query
    {
        $ids = $codes = [];
        foreach ($values as $value) {
            if ($value === 'current') {
                $element = $context->page->element;
                if (!$element || ($target && (int) $element->content_id !== $target)) {
                    throw new BlockError('current.missing', "На этой странице не открыта запись, на которую ссылается поле $name");
                }
                $ids[] = (int) $element->id;
            } elseif (ctype_digit($value)) {
                $ids[] = (int) $value;
            } else {
                $codes[] = $value;
            }
        }
        if (!$codes) {
            return $ids;
        }

        return (new Query)->select('id')->from('{{%cms_content_element}}')->andWhere(['cms_site_id' => $context->site->id])
            ->andFilterWhere(['content_id' => $target])->andWhere(['or', ['id' => $ids], ['code' => $codes]]);
    }
}
