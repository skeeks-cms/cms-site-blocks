<?php
// Три случая на снимках настоящих данных (fixtures/, снимает stand/live.php).
use skeeks\siteblocks\template\{ArrayFragments, Template};
use skeeks\siteblocks\template\liquid\LiquidEngine;

require_once __DIR__.'/support/sources.php';

function fixture(string $name): array
{
    return json_decode(file_get_contents(__DIR__."/fixtures/$name.json"), true, 64, JSON_THROW_ON_ERROR);
}
function caseHtml(string $name, array $items): string
{
    $result = (new LiquidEngine(new ArrayFragments(Sources::template('menu-item'))))->render(Sources::template($name), ['items' => $items], new class implements skeeks\siteblocks\template\RenderHost {
        public function thumb(array $image, int $width, int $height, ?string $crop = null): string { return "/thumb/{$image['id']}.webp"; }
        public function element(string $name, array $record, array $args): string { return ''; }
    });
    ok($result->ok(), (string) $result->error);
    return $result->html;
}
function doc(string $html): DOMXPath
{
    $dom = new DOMDocument;
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="UTF-8"><div>'.$html.'</div>');
    return new DOMXPath($dom);
}
/** Подменяет все строки данных, кроме адресов: так данные мог бы испортить поставщик. */
function poison(mixed $data, string $evil, string $url): mixed
{
    if (is_array($data)) {
        foreach ($data as $key => $value) {
            $data[$key] = in_array($key, ['url', 'src'], true) && is_string($value) ? $url : poison($value, $evil, $url);
        }
        return $data;
    }
    return is_string($data) ? $evil : $data;
}

foreach (['articles', 'menu'] as $name) {
    test("case.$name.check", fn () => same([], array_map('strval', (new LiquidEngine(new ArrayFragments(Sources::template('menu-item'))))->check(Sources::template($name))->issues)));
    test("case.$name.poison", function () use ($name) {
        $clean = doc(caseHtml($name, fixture($name)));
        $html = caseHtml($name, poison(fixture($name), '"><script>alert(1)</script><img src=x onerror=alert(1)>\' onmouseover=\'x', 'javascript:alert(1)'));
        $dom = doc($html);
        same(0, $dom->query('//script')->length, 'script');
        same(0, $dom->query('//@*[starts-with(name(),"on") and name()!="onclick"]')->length, 'обработчики');
        same($clean->query('//@onclick')->length, $dom->query('//@onclick')->length, 'onclick только у кнопок');
        same(0, $dom->query('//article//@href[starts-with(.,"javascript")] | //nav//@href[starts-with(.,"javascript")]')->length, 'адреса');
        same($clean->query('//article | //li')->length, $dom->query('//article | //li')->length, 'вёрстка не сломана');
    });
}
test('case.articles', function () {
    $items = fixture('articles');
    $dom = doc(caseHtml('articles', $items));
    same(24, $dom->query('//article')->length);
    same($items[0]['name'], $dom->query('//h3/a')->item(0)->textContent);
    same(date('Y-m-d', $items[0]['date']), $dom->query('//time/@datetime')->item(0)->nodeValue);
    same('<div class="posts">  <p>Статей пока нет</p></div>', str_replace("\n", '', caseHtml('articles', [])));
});
test('case.menu', function () {
    $dom = doc(caseHtml('menu', fixture('menu')));
    same(3, $dom->query('//li[contains(@class,"is-open")]')->length, 'открыта одна ветка');
    same(1, $dom->query('//a[@aria-current="page"]')->length);
    same(1, $dom->query('//nav/ul/li/ul/li/ul')->length, 'третий уровень — только у открытого');
});
