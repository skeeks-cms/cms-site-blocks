<?php
/**
 * Страница для проверки настоящим браузером: случайные вредные тексты записей после чистки и после показа шаблоном.
 *   docker exec sxblk-php php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/browser.php 8000 > cases.html
 * Открыть в браузере: в заголовке — «OK» или число нарушений. Нарушение: выполнился код или страница после поля сдвинулась.
 */
require __DIR__.'/../vendor/autoload.php';
use skeeks\siteblocks\html\{HtmlCleaner, Markup};
use skeeks\siteblocks\template\{ArrayFragments, RenderHost, Template, Type};
use skeeks\siteblocks\template\liquid\LiquidEngine;

mt_srand((int) ($argv[2] ?? 5));
$bits = ['<', '>', '/', '"', "'", '=', ' ', "\n", '`', '&', ';', '&lt;', '&#60;', '&quot;', '<p>', '</p>', '<b title="', '<a href=\'', 'javascript:hit(1)', '</div>', '<div>', '<table>', '<tr>', '<td>', '</td>', '<li>', '<!--', '-->', '--!>', '<script>', 'hit(1)', '</script>',
    '<style>', '</style>', '<svg>', '<math>', '<mi>', '<mtext>', '<annotation-xml encoding="text/html">', '<foreignObject>', '<img src=x onerror=hit(1)>', ' onmouseover=hit(1) ', '<iframe srcdoc="<script>parent.hit(1)</script>">', '<textarea>', '</textarea>', '<title>', '</title>', '<noscript>', '</noscript>',
    '<select>', '<option>', '<template>', '<form>', '<input autofocus onfocus=hit(1)>', '<details open ontoggle=hit(1)>', '<video><source onerror=hit(1)>', '<a>', '</a>', '<h1>', '<plaintext>', '<xmp>', '<![CDATA[', ']]>', '<base href=//x>', '<main id=after>', '</main>', '<sx-block type=menu>', 'data-sx-item=1', "\u{2028}", 'я', '</article>', '</section>'];
$host = new class implements RenderHost {
    public function thumb(array $image, int $width, int $height, ?string $crop = null): string { return '#'; }
    public function element(string $name, array $record, array $args): string { return ''; }
};
$engine = new LiquidEngine(new ArrayFragments);
$type = Type::object('content', ['name' => Type::string(), 'text' => Type::html(), 'url' => Type::url()]);
$template = new Template('t', '<article title="{{ item.name }}"><a href="{{ item.url }}">{{ item.name }}</a><div>{{ item.text | raw }}</div></article>', ['item' => $type]);
$cases = [];
for ($i = 0; $i < (int) ($argv[1] ?? 3000); $i++) {
    $evil = '';
    for ($j = mt_rand(1, 14); $j > 0; $j--) {
        $evil .= $bits[mt_rand(0, count($bits) - 1)];
    }
    $result = $engine->render($template, ['item' => ['name' => $evil, 'url' => $evil, 'text' => HtmlCleaner::clean($evil)]], $host);
    $result->error === null or exit("ошибка показа: {$result->error}");
    $cases[] = [$evil, Markup::mark($result->html, ['data-sx-item' => 'x:1'])];
}
$json = json_encode($cases, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
echo <<<HTML
<!doctype html><meta charset="utf-8"><title>идёт</title><div id="place"></div><pre id="log"></pre>
<script>
let hits = 0; window.hit = () => { hits++; };
const cases = $json, bad = [], place = document.getElementById('place');
for (const [evil, html] of cases) {
    // так страницу разбирает браузер
    const page = new DOMParser().parseFromString('<!doctype html><body><section id="before">' + html + '</section><main id="tail">1</main></body>', 'text/html');
    const tail = page.getElementById('tail'), before = page.getElementById('before');
    const ok = tail && tail.parentNode === page.body && before.children.length === 1 && before.firstElementChild.tagName === 'ARTICLE' && before.firstElementChild.children.length === 2
        && page.querySelectorAll('script,style,svg,math,form,input,textarea,template,sx-block').length === 0 && page.querySelectorAll('[data-sx-item]').length === 1
        && ![...page.querySelectorAll('*')].some(e => [...e.attributes].some(a => /^on|^srcdoc$/i.test(a.name) || (/^(href|src|action)$/i.test(a.name) && /^\\s*javascript:/i.test(a.value))));
    if (!ok) bad.push([evil, html]);
    place.innerHTML = html; // и выполняет обработчики, если они уцелели
}
place.innerHTML = '';
setTimeout(() => {
    document.title = bad.length || hits ? 'НАРУШЕНИЙ ' + bad.length + ', код выполнен ' + hits : 'OK ' + cases.length;
    document.getElementById('log').textContent = document.title + '\\n' + JSON.stringify(bad.slice(0, 5), null, 1);
}, 1500);
</script>
HTML;
