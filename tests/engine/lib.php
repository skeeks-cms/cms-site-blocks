<?php
// Общая часть испытаний. SX_SRC подменяет папку с кодом: так проверяются намеренные поломки.
use skeeks\siteblocks\template\{ArrayFragments, Budget, CheckResult, Limits, RenderHost, RenderResult, Template, Type};
use skeeks\siteblocks\template\liquid\element\CartButtonTag;
use skeeks\siteblocks\template\liquid\LiquidEngine;

error_reporting(E_ALL);
set_error_handler(function ($no, $text, $file, $line) { throw new ErrorException($text, 0, $no, $file, $line); });
date_default_timezone_set('Europe/Moscow');
if ($src = getenv('SX_SRC')) {
    spl_autoload_register(function ($class) use ($src) {
        $prefix = 'skeeks\\siteblocks\\';
        if (str_starts_with($class, $prefix)) {
            $file = $src.'/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            is_file($file) and require $file;
        }
    }, true, true);
}
$loader = require __DIR__.'/../vendor/autoload.php';
if ($src) { // composer ставит себя первым
    $loader->unregister();
    $loader->register(false);
}

require __DIR__.'/support/CartButtonTag.php';

final class TestHost implements RenderHost
{
    public array $calls = [];
    public function thumb(array $image, int $width, int $height, ?string $crop = null): string
    {
        return "/thumb/{$image['id']}-{$width}x{$height}".($crop === null ? '' : "-$crop").'.webp';
    }
    public function element(string $name, array $record, array $args): string
    {
        $this->calls[] = [$name, $record['id'], $args];
        return '<button type="button" class="'.htmlspecialchars($args['class'] ?? '').'" onclick="sx.Shop.addProduct('.(int) $record['id'].', 1); return false;">'.htmlspecialchars($args['label'] ?? 'В корзину').'</button>';
    }
}

require_once __DIR__.'/check.php';

/** Запись, на которой держатся испытания: все виды полей и связи. */
function itemType(): Type
{
    static $type;
    $region = fn () => ['name' => Type::string(), 'country' => Type::link('country', fn () => ['name' => Type::string()])];
    $city = fn () => ['name' => Type::string(), 'props' => Type::object('props', fn () => ['region' => Type::link('region', $region)])];

    return $type ??= Type::object('product', fn () => [
        'id' => Type::int(), 'name' => Type::string(), 'url' => Type::url(), 'text' => Type::html(),
        'price' => Type::string(), 'old_price' => Type::string(), 'count' => Type::int(), 'date' => Type::date(), 'sale' => Type::bool(),
        'image' => Type::image(), 'images' => Type::list(Type::image()), 'tags' => Type::list(Type::string()),
        'props' => Type::object('props', fn () => ['city' => Type::link('city', $city), 'cities' => Type::list(Type::link('city', $city))]),
    ]);
}
function item(array $over = []): array
{
    return $over + [
        'id' => 7, 'name' => 'Плитка', 'url' => '/p/7', 'text' => '<p>Текст</p>', 'price' => '100 ₽', 'old_price' => '', 'count' => 3,
        'date' => '2026-12-26', 'sale' => false, 'image' => ['id' => 55, 'src' => '/i.jpg', 'alt' => 'фото', 'width' => 10, 'height' => 10],
        'images' => [], 'tags' => ['новинка', 'хит'], 'purchase_price' => '40 ₽',
        'props' => [
            'city' => ['name' => 'Химки', 'props' => ['region' => ['name' => 'Московская', 'country' => ['name' => 'Россия']]]],
            'cities' => [['name' => 'Химки'], ['name' => 'Тверь']],
        ],
    ];
}
function template(string $source, ?array $params = null, string $code = 'test'): Template
{
    return new Template($code, $source, $params ?? ['item' => itemType(), 'items' => Type::list(itemType())]);
}
function engine(array $fragments = [], ?Limits $limits = null): LiquidEngine
{
    return new LiquidEngine(new ArrayFragments(...$fragments), $limits ?? new Limits, [CartButtonTag::class]);
}
function render(string $source, array $over = [], array $fragments = [], ?Limits $limits = null, ?RenderHost $host = null): RenderResult
{
    return engine($fragments, $limits)->render(template($source), ['item' => item($over), 'items' => [item($over), item(['id' => 8] + $over)]], $host ?? new TestHost);
}
function html(string $source, array $over = [], array $fragments = []): string
{
    $result = render($source, $over, $fragments);
    ok($result->ok(), "$source — ошибка: ".$result->error);
    return $result->html;
}
function check(string $source, array $fragments = [], ?Limits $limits = null): CheckResult
{
    return engine($fragments, $limits)->check(template($source));
}
/** Коды проверки, которая собирает все ошибки: так смотрят шаблон до публикации. */
function collected(string $source, array $fragments = []): array
{
    $engine = new LiquidEngine(new ArrayFragments(...$fragments), new Limits, [CartButtonTag::class], collect: true);

    return array_map(fn ($issue) => $issue->code, $engine->check(template($source))->issues);
}
/** Шаблон не проходит и проверку, и показ: защита не зависит от того, вызвали ли проверку. */
function refused(string $code, string $source, array $fragments = []): void
{
    $result = render($source, [], $fragments);
    same($code, $result->error?->code, "показ $source ({$result->error}) {$result->html}");
    same('', $result->html, "остаток HTML $source");
    same([$code], array_map(fn ($i) => $i->code, check($source, $fragments)->issues), "проверка $source");
    ok(in_array($code, collected($source, $fragments), true), "полная проверка пропустила $code: $source — ".implode(', ', collected($source, $fragments)));
}
/** Коды замечаний проверки. */
function issues(array $codes, string $source, array $fragments = []): void
{
    $result = check($source, $fragments);
    same($codes, array_map(fn ($i) => $i->code, $result->issues), $source.' '.implode('; ', $result->issues));
    same([], array_diff($codes, collected($source, $fragments)), "полная проверка пропустила: $source");
    $codes === [] and same([], collected($source, $fragments), "полная проверка придумала ошибку: $source");
}
