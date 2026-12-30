<?php
// Источник с подписью: готовый блок верен, пока совпадает подпись его записей. Источник испытательный — пакет о магазине не знает.
use skeeks\siteblocks\BlockError;
use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\source\{CacheRule, CountedSource, ItemList, Param, SignedSource, SourceContext, SourceInterface};
use skeeks\siteblocks\template\Type;

/** Склад записей «номер => значение»; что сделал показ — в $calls. */
final class SignedStock implements SourceInterface, SignedSource, CountedSource
{
    public static array $rows = [];
    public static array $calls = [];
    public static ?string $variant = '';
    public static bool $isSigned = true;
    /** @var array<string, Closure> что случится посреди показа */
    public static array $on = [];
    public static ?SourceContext $context = null;

    private static function called(string $name): void
    {
        self::$calls[] = $name;
        isset(self::$on[$name]) && (self::$on[$name])();
    }

    public function title(): string { return 'Склад'; }
    public function params(): array { return ['limit' => Param::int('Сколько', 3, 60), 'skip' => Param::int('Пропустить', 0, 60, 0)]; }
    public function type(?array $params, SourceContext $context): Type { return Type::object('stock', ['id' => Type::int(), 'v' => Type::string()]); }
    public function placeScopes(array $params, SourceContext $context): array { return []; }
    public function cache(array $params, SourceContext $context): ?CacheRule { return self::$variant === null ? $context->live('вид посетителя неизвестен') : new CacheRule([DataTags::content(1, 1)], self::$variant); }
    public function load(array $params, SourceContext $context): ItemList { return $this->loadIds($this->ids($params, $context), $params, $context); }

    public function ids(array $params, SourceContext $context): array
    {
        $ids = array_slice(array_keys(self::$rows), $params['skip'] ?? 0, $params['limit']);
        self::called('ids');

        return $ids;
    }

    public function prepare(array $params, SourceContext $context): void { self::called('prepare'); }

    public function visible(array $ids, array $params, SourceContext $context): array
    {
        self::called('visible');

        return array_values(array_filter($ids, fn ($id) => isset(self::$rows[$id])));
    }

    public function signature(array $ids, array $params, SourceContext $context): ?string
    {
        self::called('signature');

        return self::$isSigned ? serialize(array_map(fn ($id) => self::$rows[$id] ?? null, $ids)) : $context->live('подписать нечем');
    }

    public function loadIds(array $ids, array $params, SourceContext $context): ItemList
    {
        self::$context = $context;
        self::called('load');
        $rows = array_filter(array_map(fn ($id) => isset(self::$rows[$id]) ? ['id' => $id, 'v' => self::$rows[$id]] : null, $ids));

        return new ItemList(array_values($rows), array_map(fn ($row) => "stock:{$row['id']}", array_values($rows)));
    }

    public function total(array $params, SourceContext $context): int { self::called('total'); return count(self::$rows); }
}
Yii::$app->params['siteBlocks']['sources']['stock'] = SignedStock::class;
Fixture::page();
view('sg', 'stock', ['item' => '<b>{{ item.v }}</b>', 'wrapper' => '<div>{{ items }}</div>', 'empty' => 'пусто']);
view('sg-total', 'stock', ['item' => '<b>{{ item.v }}</b>', 'wrapper' => '<div>{{ total }}:{{ items }}</div>']);
view('sg-bare', 'stock', ['item' => '', 'wrapper' => '<div>всего {{ total }}</div>']);
$show = function (string $attributes = '', string $view = 'sg', array $config = []) use (&$result): string {
    SignedStock::$calls = [];
    $page = Fixture::page($config);
    $html = trim(preg_replace('~\s+~u', ' ', strip_tags(str_replace('</b>', ' ', $page->prepare("<sx-block type=\"stock\" view=\"$view\" $attributes>ЗАПАС</sx-block>")))));
    $result = $page->results()[0];

    return $html;
};
$start = function (): void {
    Yii::$app->cache->flush();
    [SignedStock::$rows, SignedStock::$variant, SignedStock::$isSigned, SignedStock::$on] = [[1 => 'а', 2 => 'б', 3 => 'в', 4 => 'г'], '', true, []];
};

test('signed.hit', function () use ($show, $start, &$result) {
    $start();
    same(['а б в', false, '', ['prepare', 'ids', 'signature', 'load']], [$show(), $result->cached, $result->live, SignedStock::$calls]);
    same(['а б в', true, '', ['signature']], [$show(), $result->cached, $result->live, SignedStock::$calls], 'из кеша — одна подпись');
    // Изменилась запись: меток никто не сбрасывал, показ уже новый, а список заново не ищется.
    SignedStock::$rows[2] = 'Б';
    same(['а Б в', false, ['signature', 'prepare', 'visible', 'signature', 'load']], [$show(), $result->cached, SignedStock::$calls]);
    same(['а Б в', true], [$show(), $result->cached]);
    // Запись выпала: место занимает следующая.
    unset(SignedStock::$rows[1]);
    same(['Б в г', ['signature', 'prepare', 'visible', 'ids', 'signature', 'load']], [$show(), SignedStock::$calls]);
    // Чего в списке нет, того подпись не касается.
    SignedStock::$rows[5] = 'д';
    same(['Б в г', true], [$show(), $result->cached]);
    SignedStock::$rows = [];
    same(['пусто', 'empty'], [$show(), $result->status]);
    same(['пусто', true], [$show(), $result->cached], 'пустой тоже хранится');
});
test('signed.visitors', function () use ($show, $start, &$result) {
    $start();
    $show();
    SignedStock::$variant = 'опт';
    $show();
    same(false, $result->cached, 'другой вид посетителя — другой блок');
    $show();
    same(true, $result->cached);
    // Вид посетителя неизвестен или подписи нет: блок показан, не сохранён и чужой не взят.
    foreach ([fn () => SignedStock::$variant = null, fn () => [SignedStock::$variant, SignedStock::$isSigned] = ['', false]] as $i => $turn) {
        $turn();
        $marker = SignedStock::$rows[1] = "новый $i";
        same([true, false, ['вид посетителя неизвестен', 'подписать нечем'][$i]], [str_contains($show(), $marker), $result->cached, $result->live]);
        $show();
        same([false, true], [$result->cached, in_array('load', SignedStock::$calls, true)]);
    }
});
test('signed.race', function () use ($show, $start, &$result) {
    // Изменилось после подписи, до загрузки: показано новое, но под старой подписью. Следующий показ собирает заново.
    $start();
    SignedStock::$on['load'] = function () { SignedStock::$rows[1] = 'после'; SignedStock::$on = []; };
    $show();
    same(['после б в', false], [$show(), $result->cached]);
    same(true, [$show(), $result->cached][1]);
    // И наоборот: загружено старое, записано после правки.
    $start();
    SignedStock::$rows[1] = 'старое';
    $show();
    SignedStock::$rows[1] = 'новое';
    same('новое б в', $show());
    // Вид посетителя сменился, пока готовились: под прежним ключом блок не хранится.
    $start();
    SignedStock::$on['prepare'] = fn () => SignedStock::$variant = 'опт';
    $show();
    same('вид посетителя изменился во время сборки', $result->live);
    SignedStock::$on = [];
    $show();
    same(false, $result->cached);
    // Метку сбросили посреди сборки: блок с прежней не остаётся.
    $start();
    SignedStock::$on['ids'] = function () { DataTags::invalidate([DataTags::content(1, 1)]); SignedStock::$rows = [9 => 'первый'] + SignedStock::$rows; SignedStock::$on = []; };
    $show();
    same(['первый а б', false], [$show(), $result->cached], 'метка прочитана до списка');
});
test('signed.snapshot', function () use ($show, $start, &$result) {
    $db = Yii::$app->db;
    $inside = null;
    $start();
    SignedStock::$on['load'] = function () use ($db, &$inside) {
        $inside = [$db->getTransaction() !== null, $db->enableQueryCache];
        SignedStock::$context->cache->remember(['signed-test'], [DataTags::site()], fn () => 'из снимка');
    };
    $show();
    same([true, false], $inside, 'сборка — на снимке базы');
    same([null, true], [$db->getTransaction(), $db->enableQueryCache], 'после сборки всё как было');
    same(false, (new skeeks\siteblocks\cache\BlockCache(Yii::$app->cache, 60))->get(['signed-test']), 'из снимка в общий кеш не пишут');
    SignedStock::$on = [];
    $show();
    same(true, $result->cached);
    // Показ из кеша транзакции не открывает.
    $count = 0;
    $db->on('beginTransaction', $on = function () use (&$count) { $count++; });
    $show();
    same([true, 0], [$result->cached, $count]);
    // Ошибка посреди сборки: транзакция закрыта.
    $start();
    SignedStock::$on['load'] = fn () => throw new BlockError('stock.broken', 'сломано');
    $show();
    same([1, null, true], [$count, $db->getTransaction(), $db->enableQueryCache]);
    $db->off('beginTransaction', $on);
    // Открыта чужая транзакция: своего снимка нет — блок показан, не сохранён, чужая не тронута.
    $start();
    $foreign = $db->beginTransaction();
    foreach ([1, 2] as $_) { same(['а б в', false, 'база занята чужой транзакцией'], [$show(), $result->cached, $result->live]); }
    same(true, $foreign->getIsActive());
    $foreign->rollBack();
    $show(); $show();
    same(true, $result->cached);
});
test('signed.duration', function () use ($show, $start, &$result) {
    $start();
    $show('', 'sg', ['listDuration' => 1]);
    SignedStock::$rows = [9 => 'первый'] + SignedStock::$rows;
    usleep(2100000);
    same(['первый а б', false], [$show(), $result->cached], 'новая запись — не позже срока списка');
    // Правка записи срок списка не продлевает.
    $start();
    $show('', 'sg', ['listDuration' => 2]);
    usleep(1100000);
    SignedStock::$rows[1] = 'А';
    $show('', 'sg', ['listDuration' => 100]);
    same(['signature', 'prepare', 'visible', 'signature', 'load'], SignedStock::$calls);
    SignedStock::$rows = [9 => 'первый'] + SignedStock::$rows;
    usleep(1900000);
    same('первый А б', $show());
});
test('signed.total', function () use ($show, $start, &$result) {
    $start();
    same(['4:а б в', ['prepare', 'ids', 'total', 'signature', 'load']], [$show('', 'sg-total'), SignedStock::$calls]);
    same(['4:а б в', true], [$show('', 'sg-total'), $result->cached]);
    same(['4:а б в г', false], [$show('limit="9"', 'sg-total'), in_array('total', SignedStock::$calls, true)], 'показаны все — считать незачем');
    same('4:в г', $show('skip="2" limit="9"', 'sg-total'), 'число — вместе с пропущенными');
    same('4:г', $show('skip="3"', 'sg-total'));
    same(['4:г', true], [$show('skip="3"', 'sg-total'), $result->cached]);
    same(['всего 4', ['prepare', 'total', 'signature']], [$show('', 'sg-bare'), SignedStock::$calls]);
    same(['всего 4', true], [$show('', 'sg-bare'), $result->cached]);
    SignedStock::$rows[1] = 'А';
    same('4:А б в', $show('', 'sg-total'), 'число — от прежнего списка');
});
test('signed.errors', function () use ($show, $start, &$result) {
    $break = function () { SignedStock::$on['load'] = fn () => throw new BlockError('stock.broken', 'сломано'); };
    $start();
    $break();
    same(['ЗАПАС', 'stock.broken'], [$show(), $result->code]);
    $show();
    same(['stock.broken', false], [$result->code, in_array('load', SignedStock::$calls, true)], 'ошибка помнится: предел на неё второй раз не тратится');
    // Другому посетителю — не она, а его блок.
    SignedStock::$variant = 'опт';
    SignedStock::$on = [];
    same('а б в', $show());
    SignedStock::$variant = '';
    same('ЗАПАС', $show());
    // Запись исправили — ошибки нет сразу.
    SignedStock::$rows[1] = 'исправлен';
    same('исправлен б в', $show());
    // Ошибка списка и ошибка блока без хранения не помнятся вовсе: сверять их не с чем.
    foreach (['ids' => fn () => null, 'load' => fn () => SignedStock::$isSigned = false] as $where => $turn) {
        $start();
        $turn();
        SignedStock::$on[$where] = fn () => throw new BlockError('stock.broken', 'сломано');
        same('ЗАПАС', $show());
        SignedStock::$on = [];
        same('а б в', $show(), $where);
    }
});
test('signed.about', function () use ($show, $start, &$result) {
    $start();
    $log = Yii::getLogger();
    $said = function () use ($log, $show): string {
        $from = count($log->messages);
        $show();

        return implode('|', array_map(fn ($m) => $m[0], array_filter(array_slice($log->messages, $from), fn ($m) => $m[2] === skeeks\siteblocks\SiteBlocks::LOG.'\show' && is_string($m[0]))));
    };
    $interval = $log->flushInterval;
    $log->flushInterval = PHP_INT_MAX;
    ok(str_ends_with($got = $said(), ': собран и сохранён'), $got);
    ok(str_ends_with($got = $said(), ': из кеша'), $got);
    SignedStock::$isSigned = false;
    ok(str_ends_with($got = $said(), ': собран, не хранится: подписать нечем'), $got);
    $log->flushInterval = $interval;
    // Просмотр черновика общий кеш не читает и в него не пишет, но подпись спрашивает: причина видна.
    $start();
    $show('', 'sg', ['isolated' => true]);
    same([false, ''], [$result->cached, $result->live]);
    $show();
    same(false, $result->cached);
    $show('', 'sg', ['isolated' => true]);
    same(false, $result->cached);
});
