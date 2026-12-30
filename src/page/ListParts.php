<?php
namespace skeeks\siteblocks\page;

use skeeks\siteblocks\assets\PartChoicesAsset;
use skeeks\siteblocks\assets\PartMapAsset;
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\source\ContactsSource;
use skeeks\siteblocks\source\ContentSource;
use skeeks\siteblocks\source\ContentTypes;
use skeeks\siteblocks\source\ItemList;
use skeeks\siteblocks\source\Properties;
use skeeks\siteblocks\source\SectionSource;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\source\SourceInterface;
use skeeks\siteblocks\template\liquid\OutputNode;
use yii\web\View;

/**
 * Готовые части обёртки блока: карта и кнопки выбора. Собираются из тех же записей, что и список, поэтому лишнего не покажут: чего посетителю
 * нельзя, того нет и в записях. Всё из данных экранируется здесь.
 *
 * Классы sx-part-…, признаки data-sx-…, событие sx:block:update и переменная --sx-map-height — договор с авторами.
 */
final class ListParts
{
    private const CHOICES = ['string', 'enum', 'content', 'section', 'link'];
    /** Подписи на языке сайта; для остальных языков — английские. */
    private const LABELS = ['ru' => ['all' => 'Все', 'map' => 'Карта'], 'en' => ['all' => 'All', 'map' => 'Map']];
    private const SERVICE = 'https://api-maps.yandex.ru/2.1/';

    /**
     * @param array<string, array<string, string>> $parts часть => её параметры; поле уже найдено
     * @param list<string> $uses поля, которые нужны частям, даже если карточка их не выводит
     * @param list<array{0: string, 1: string}> $notices
     */
    private function __construct(private readonly array $parts, private readonly ?Properties $properties, public readonly array $uses, public readonly array $notices) {}

    /** Стоит ли в обёртке готовая часть. Обёртки без неё идут прежним путём, своим движком. */
    public static function isIn(string $wrapper): bool
    {
        return str_contains($wrapper, 'part') && \skeeks\siteblocks\Pcre::match('~\{%-?\s*part\b~', $wrapper);
    }

    /**
     * Что загрузить ради частей. Поле удалили уже после публикации — часть пропадает, а список остаётся.
     *
     * @param array<string, array<string, string>> $parts
     */
    public static function plan(array $parts, SourceInterface $source, array $params, SourceContext $context): self
    {
        $properties = self::properties($source, $params, $context);
        $known = $uses = $notices = [];
        foreach ($parts as $name => $args) {
            [$field, $problem] = self::field($name, $args, $source, $properties, true);
            if ($problem) {
                $notices[] = [$problem[0], $problem[1].". Список показан без части «{$name}»"];
                continue;
            }
            $known[$name] = ['field' => (string) $field] + $args;
            if ($name === 'map' && $source instanceof ContactsSource) {
                $uses[] = 'item.addresses[].value';
                continue;
            }
            $path = "item.props.$field".($properties->about($field)['multiple'] ? '[]' : '');
            // У связи нужны номер и название, у простого поля — оно само.
            $uses[] = in_array($properties->about($field)['kind'], ['content', 'section', 'link'], true) ? "$path.name" : $path;
            $name === 'map' and array_push($uses, 'item.name', 'item.url');
        }

        return new self($known, $properties, $uses, $notices);
    }

    /**
     * Чем части не подходят этому источнику и этим записям.
     *
     * @param array<string, list<array<string, string>>> $partArgs часть => её параметры в каждом месте, где она стоит
     * @param array<string, mixed>|null $params параметры блока; null — ещё неизвестны
     * @return list<array{0: string, 1: string}>
     */
    public static function problems(array $partArgs, SourceInterface $source, ?array $params, SourceContext $context): array
    {
        $properties = self::properties($source, $params ?? [], $context);
        $isExact = !$source instanceof ContentSource || isset($params['content']);
        $problems = [];
        foreach ($partArgs as $name => $places) {
            foreach ($places as $args) {
                $problem = self::field($name, $args, $source, $properties, $isExact)[1];
                $problem and $problems[implode($problem)] = $problem;
            }
        }

        return array_values($problems);
    }

    private static function properties(SourceInterface $source, array $params, SourceContext $context): ?Properties
    {
        return match (true) {
            $source instanceof ContentSource => Properties::content((int) $context->site->id, isset($params['content']) ? ContentTypes::get($params['content'], $context)['id'] : null, $context),
            $source instanceof SectionSource => Properties::tree($context),
            default => null,
        };
    }

    /**
     * @param bool $isExact известно, чьи это поля: тогда «какое из нескольких» — уже ошибка
     * @return array{0: string|null, 1: array{0: string, 1: string}|null} код поля и что не так
     */
    private static function field(string $name, array $args, SourceInterface $source, ?Properties $properties, bool $isExact): array
    {
        $code = $args[$name === 'map' ? 'point' : 'field'] ?? null;
        if ($name === 'map' && $source instanceof ContactsSource) {
            return $code === null ? [null, null] : [null, ['part.argument', 'Часть «map» у контактов показывает адреса сайта: point здесь не нужен']];
        }
        if (!$properties) {
            return [null, ['part.source', "Часть «{$name}» работает с источниками ".($name === 'map' ? 'content, section и contacts' : 'content и section')]];
        }
        $fields = $properties->ofKinds($name === 'map' ? ['point'] : self::CHOICES);
        $list = $fields ? 'есть: '.implode(', ', array_keys($fields)) : ($name === 'map' ? 'а поля с точкой («Yandex карта») нет ни одного: его создают в дополнительных полях' : 'а подходящих полей нет');
        if ($code !== null) {
            return isset($fields[$code]) ? [$code, null] : [null, ['part.field', $properties->about($code)
                ? "Часть «{$name}»: поле «{$code}» другого вида, нужн".($name === 'map' ? 'а точка на карте' : 'ы строка, список, запись или раздел').", $list" : "Часть «{$name}»: поля «{$code}» нет, $list"]];
        }

        return match (true) {
            !$fields => [null, ['part.field', "Часть «map»: точку взять неоткуда, $list"]],
            count($fields) > 1 && $isExact => [null, ['part.field', "Часть «map»: полей с точкой несколько, укажите нужное — point: \"…\", $list"]],
            default => [(string) array_key_first($fields), null],
        };
    }

    /** Часть для этих записей; null — показывать нечего: ни одной точки или выбирать не из чего. */
    public function html(string $name, ItemList $list): ?PartHtml
    {
        if (!isset($this->parts[$name])) {
            return null;
        }
        $html = $name === 'map' ? $this->map($this->parts[$name], $list) : $this->choices($this->parts[$name], $list);

        return $html === '' ? null : new PartHtml($name, $html);
    }

    /** Номер записи из признака её карточки: content_element:90. */
    private static function id(string $origin): int
    {
        return (int) substr($origin, strrpos($origin, ':') + 1);
    }

    private function choices(array $args, ItemList $list): string
    {
        $about = $this->properties->about($args['field']);
        $groups = [];
        foreach ($list->items as $i => $item) {
            $value = $item['props'][$args['field']] ?? null;
            foreach ($value === null ? [] : ($about['multiple'] ? $value : [$value]) as $one) {
                $label = trim((string) (is_array($one) ? $one['name'] : $one));
                if ($label !== '') {
                    $key = is_array($one) ? "#{$one['id']}" : "=$label";
                    $groups[$key]['label'] = $label;
                    $groups[$key]['ids'][self::id($list->origins[$i])] = true;
                }
            }
        }
        if (count($groups) < 2) {
            return '';
        }
        $order = $about['kind'] === 'enum' ? array_flip($this->properties->options($args['field'])) : [];
        $collator = class_exists(\Collator::class) ? \Collator::create(\Yii::$app->language) : null;
        uasort($groups, fn ($a, $b) => ($order[$a['label']] ?? PHP_INT_MAX) <=> ($order[$b['label']] ?? PHP_INT_MAX)
            ?: ($collator ? (int) $collator->compare($a['label'], $b['label']) : strcmp(mb_strtolower($a['label']), mb_strtolower($b['label']))));
        $button = fn (string $label, string $ids, bool $isOn) => '<button type="button" class="sx-part-choices__button" data-sx-choice="'.$ids.'" aria-pressed="'.($isOn ? 'true' : 'false').'">'.self::encode($label).'</button>';
        $html = $button($args['label'] ?? self::word('all'), '*', true);
        foreach ($groups as $group) {
            $html .= $button($group['label'], implode(',', array_keys($group['ids'])), false);
        }

        // Без скрипта кнопки ничего не меняют, поэтому их и не видно.
        return '<div'.self::attributes('sx-part-choices', $args).' data-sx-part="choices" role="group" aria-label="'.self::encode($about['name']).'">'.$html.'<noscript><style>.sx-part-choices{display:none}</style></noscript></div>';
    }

    private function map(array $args, ItemList $list): string
    {
        $points = [];
        $add = function (?int $id, mixed $lat, mixed $lng, string $name, ?string $url) use (&$points): void {
            if (is_numeric($lat) && is_numeric($lng) && abs($lat) <= 90 && abs($lng) <= 180) {
                $points[] = [$id, (float) $lat, (float) $lng, $name, $url !== null && OutputNode::isSafeUrl($url) ? $url : null];
            }
        };
        foreach ($list->items as $i => $item) {
            if (isset($item['addresses'])) { // контакты: карточка у них одна на все адреса, связывать точку не с чем
                foreach ($item['addresses'] as $address) {
                    $add(null, $address['lat'], $address['lng'], (string) ($address['name'] ?: $address['value']), null);
                }
                continue;
            }
            $value = $item['props'][$args['field']] ?? null;
            foreach ($value === null ? [] : ($this->properties->about($args['field'])['multiple'] ? $value : [$value]) as $point) {
                $add(self::id($list->origins[$i]), $point['lat'], $point['lng'], (string) $item['name'], $item['url']);
            }
        }
        if (!$points) {
            return '';
        }
        $json = json_encode($points, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);

        return '<div'.self::attributes('sx-part-map', $args).' data-sx-part="map" role="region" aria-label="'.self::encode(self::word('map')).'" data-sx-points="'.self::encode($json).'"><noscript><style>.sx-part-map{display:none}</style></noscript></div>';
    }

    private static function word(string $name): string
    {
        return (self::LABELS[strtolower(substr((string) \Yii::$app->language, 0, 2))] ?? self::LABELS['en'])[$name];
    }

    private static function attributes(string $class, array $args): string
    {
        return SectionHtml::attributeText(['class' => $class.(($args['class'] ?? '') === '' ? '' : ' '.$args['class'])]);
    }

    private static function encode(string $text): string
    {
        // Прежняя разметка [sx]w=…[/sx] ищется в готовом HTML: из названия записи она выйти не должна.
        return str_replace('[', '&#91;', htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));
    }

    // ---------- показ ----------

    /** Карты включены на всех сайтах, кроме быстрых: чужие службы там подключают через подтверждение. */
    public static function areMapsEnabled(): bool
    {
        return (bool) (\Yii::$app->params['siteBlocks']['maps'] ?? !defined('QUICK_SITE'));
    }

    /** Чего не хватает карте на этом сайте; null — всё есть. Самого ключа ни в одном сообщении нет. @return array{0: string, 1: string}|null */
    public static function mapProblem(): ?array
    {
        return match (true) {
            !self::areMapsEnabled() => ['part.map.off', 'Карты на этом сайте не включены: params[siteBlocks][maps]. Список показан без карты'],
            !\Yii::$app->has('yaMap') => ['part.map.package', 'Карте нужен модуль «Яндекс карты» (skeeks/cms-ya-map), на этом сайте его нет. Список показан без карты'],
            trim((string) \Yii::$app->yaMap->api_key) === '' => ['part.map.key', 'Не указан ключ карт: «Настройки yandex карты», поле «Ключ JavaScript API». Список показан без карты'],
            default => null,
        };
    }

    /**
     * Скрипт и стили выведенной части. Ключ — здесь, в странице, а не в HTML блока: HTML лежит в кеше и уходит в ответы API.
     */
    public static function register(string $name): void
    {
        $view = \Yii::$app->get('view', false);
        if (!$view instanceof View) {
            return;
        }
        if ($name === 'choices') {
            PartChoicesAsset::register($view);

            return;
        }
        PartMapAsset::register($view);
        $language = strtolower(substr((string) \Yii::$app->language, 0, 2));
        $src = self::SERVICE.'?'.http_build_query(['apikey' => trim((string) \Yii::$app->yaMap->api_key), 'lang' => ['ru' => 'ru_RU', 'uk' => 'uk_UA', 'tr' => 'tr_TR'][$language] ?? 'en_US']);
        // Очередь, а не вызов: файл скрипта сайт может подключить и позже этой строки. На подгруженном куске она выполняется ещё раз и находит новые карты.
        $view->registerJs('(window.sxPartMap=window.sxPartMap||[]).push('.json_encode($src, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES).');', View::POS_END, 'sx-part-map');
    }
}
