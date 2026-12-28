<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\Pcre;
use skeeks\cms\models\CmsSiteAddress;
use skeeks\cms\models\CmsSiteSocial;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\template\Type;
use yii\db\Query;

/** Контакты сайта: телефоны, почта, адреса, режим работы, соцсети. Один элемент со списками внутри. */
final class ContactsSource implements SourceInterface
{
    private const DAYS = [1 => 'Пн', 2 => 'Вт', 3 => 'Ср', 4 => 'Чт', 5 => 'Пт', 6 => 'Сб', 7 => 'Вс'];

    public function title(): string
    {
        return 'Контакты сайта';
    }

    public function params(): array
    {
        return [];
    }

    public function type(?array $params, SourceContext $context): Type
    {
        $contact = fn (string $kind) => Type::list(Type::object($kind, ['value' => Type::string()->about('Как хранится')] + ($kind === 'phone' ? ['text' => Type::string()->about('Для людей: +7 (495) 000-00-00 доб. 12')] : [])
            + ['name' => Type::string(), 'url' => Type::url()]));
        $hours = ['hours' => Type::string()->about('Режим работы строкой: Пн–пт, 9:00–18:00'), 'hours_full' => Type::string()->about('Режим работы полностью: Понедельник–пятница, 9:00–18:00')];
        $schedule = Type::list(Type::object('schedule', ['days' => Type::string(), 'from' => Type::string(), 'to' => Type::string()]));

        return Type::object('contacts', [
            'phones' => $contact('phone')->about('Телефоны; url — tel:'),
            'emails' => $contact('email')->about('Почта; url — mailto:'),
            'addresses' => Type::list(Type::object('address', [
                'value' => Type::string(), 'name' => Type::string(), 'lat' => Type::float(), 'lng' => Type::float(), 'image' => Type::image(),
                'phones' => $contact('phone'), 'emails' => $contact('email'), 'schedule' => $schedule,
            ] + $hours))->about('Адреса; без своего режима работы — режим сайта'),
            'schedule' => $schedule->about('Режим работы: дни, часы'),
        ] + $hours + [
            'socials' => Type::list(Type::object('social', ['type' => Type::string(), 'name' => Type::string(), 'url' => Type::url()]))->about('Соцсети и мессенджеры'),
        ])->about('Контакты');
    }

    public function load(array $params, SourceContext $context): ItemList
    {
        $siteId = (int) $context->site->id;
        $rows = fn (string $table, array $where) => (new Query)->from($table)->andWhere($where)
            ->orderBy(['priority' => SORT_ASC, 'id' => SORT_ASC])->limit(200)->all(\Yii::$app->db);
        // Скрытое в карточке сайта посетитель не видит. Пока обновление базы не применено, колонки ещё нет.
        $shown = ['cms_site_id' => $siteId] + (CmsSiteAddress::hasSiteVisibility() ? ['is_active' => 1] : []);
        $phone = fn (array $row) => ['value' => $row['value'], 'text' => ContactText::phone((string) $row['value']), 'name' => $row['name'], 'url' => self::tel((string) $row['value'])];
        $email = fn (array $row) => ['value' => $row['value'], 'name' => $row['name'], 'url' => 'mailto:'.$row['value']];

        // Режим сайта читается из базы, а не из записи сайта в памяти: она живёт в кеше отдельно.
        $work = self::rows((new Query)->select('work_time')->from('{{%cms_site}}')->where(['id' => $siteId])->scalar(\Yii::$app->db));
        $schedule = self::schedule($work);
        $addresses = [];
        if ($context->uses('addresses')) {
            $list = $rows(CmsSiteAddress::tableName(), $shown);
            $ids = array_column($list, 'id');
            $own = [];
            foreach (['phones' => ['{{%cms_site_address_phone}}', $phone], 'emails' => ['{{%cms_site_address_email}}', $email]] as $field => [$table, $make]) {
                if ($ids && $context->uses("addresses[].$field")) {
                    foreach ($rows($table, ['cms_site_address_id' => $ids]) as $row) {
                        $own[$row['cms_site_address_id']][$field][] = $make($row);
                    }
                }
            }
            $files = $context->uses('addresses[].image') ? Files::load(array_column($list, 'cms_image_id')) : [];
            foreach ($list as $row) {
                $times = self::rows($row['work_time']) ?: $work;
                $addresses[] = [
                    'value' => $row['value'], 'name' => $row['name'], 'lat' => (float) $row['latitude'] ?: null, 'lng' => (float) $row['longitude'] ?: null,
                    'image' => $context->image($files[(int) $row['cms_image_id']] ?? null, (string) ($row['name'] ?: $row['value'])),
                    'phones' => $own[$row['id']]['phones'] ?? [], 'emails' => $own[$row['id']]['emails'] ?? [],
                    'schedule' => self::schedule($times),
                ] + self::hours($times);
            }
        }
        $types = CmsSiteSocial::getSocialTypes();
        $item = [
            'phones' => $context->uses('phones') ? array_map($phone, $rows('{{%cms_site_phone}}', $shown)) : [],
            'emails' => $context->uses('emails') ? array_map($email, $rows('{{%cms_site_email}}', $shown)) : [],
            'addresses' => $addresses,
            'schedule' => $schedule,
            'socials' => $context->uses('socials') ? array_map(fn ($row) => ['type' => $row['social_type'], 'name' => $row['name'] ?: ($types[$row['social_type']] ?? null), 'url' => $row['url']],
                $rows('{{%cms_site_social}}', $shown)) : [],
        ] + self::hours($work);

        // Режим работы без единого контакта — ещё не контакты; нужен он один — шаблон других полей не называет.
        $filled = $item['phones'] || $item['emails'] || $item['addresses'] || $item['socials']
            || ($schedule && !$context->uses('phones') && !$context->uses('emails') && !$context->uses('addresses') && !$context->uses('socials'));

        return new ItemList($filled ? [$item] : [], ['contacts']);
    }

    public function cache(array $params, SourceContext $context): ?CacheRule
    {
        return new CacheRule([DataTags::contacts((int) $context->site->id), DataTags::files()]);
    }

    public function placeScopes(array $params, SourceContext $context): array
    {
        return [];
    }

    /** Добавочный в ссылку не входит: телефон набрал бы его вместе с номером. */
    private static function tel(string $phone): ?string
    {
        $number = Pcre::replace('~(?!^\+)\D~', '', trim(Pcre::split('~доб|ext|#|,~iu', $phone)[0]));

        return strlen($number) > 2 ? 'tel:'.$number : null;
    }

    /** @return array{hours: ?string, hours_full: ?string} */
    private static function hours(array $rows): array
    {
        return ['hours' => ContactText::hours($rows, false), 'hours_full' => ContactText::hours($rows, true)];
    }

    /** @return list<array{ranges: list<array{0: int, 1: int}>, from: ?string, to: ?string}> дни подряд — парой «первый, последний» */
    private static function rows(mixed $json): array
    {
        $rows = is_string($json) && $json !== '' ? json_decode($json, true) : null;
        $result = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $days = array_values(array_unique(array_filter(array_map('intval', (array) ($row['day'] ?? [])), fn ($day) => isset(self::DAYS[$day]))));
            sort($days);
            $ranges = [];
            foreach ($days as $i => $day) {
                if ($i > 0 && $days[$i - 1] === $day - 1) {
                    $ranges[array_key_last($ranges)][1] = $day;
                } else {
                    $ranges[] = [$day, $day];
                }
            }
            $time = fn (string $name) => is_scalar($row[$name.'Hour'] ?? null) && $row[$name.'Hour'] !== ''
                ? sprintf('%02d:%02d', (int) $row[$name.'Hour'], (int) (is_scalar($row[$name.'Minutes'] ?? null) ? $row[$name.'Minutes'] : 0)) : null;
            if ($ranges) {
                $result[] = ['ranges' => $ranges, 'from' => $time('start'), 'to' => $time('end')];
            }
        }

        return $result;
    }

    /** Дни подряд — диапазоном: «Пн–Пт». */
    private static function schedule(array $rows): array
    {
        return array_map(fn ($row) => [
            'days' => implode(', ', array_map(fn ($part) => $part[0] === $part[1] ? self::DAYS[$part[0]] : self::DAYS[$part[0]].($part[1] - $part[0] > 1 ? '–' : ', ').self::DAYS[$part[1]], $row['ranges'])),
            'from' => $row['from'], 'to' => $row['to'],
        ], $rows);
    }
}
