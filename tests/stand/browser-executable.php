<?php
/**
 * Страница для настоящего браузера: случайный HTML, в котором security\Executable кода не нашёл. Браузер разбирает его со включёнными
 * сценариями и ищет в готовом документе то, что выполнилось бы. Нашёл — разбор пропустил обход.
 *   docker exec sxblk-php sh -c 'php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/browser-executable.php 4000 1 > /app/new/frontend/web/uploads/sx-exec.html'
 * Третий параметр edit: случайная правка рядом с уже стоящим кодом, в которой разбор нового не увидел; браузер сверяет, что код прежний.
 * Третий параметр seams: текст с блоками, в котором разбор кода не нашёл, — таким, каким он вышел бы на страницу.
 * Третий параметр directed: направленный перебор — необычные пробелы в концах тегов, признаки между именем и значением.
 * Открыть /uploads/sx-exec.html: в заголовке — «OK» или число пропусков.
 */
require __DIR__.'/../vendor/autoload.php';
use skeeks\siteblocks\security\Executable;

mt_srand((int) ($argv[2] ?? 1));
$bits = ['<', '>', '/', '"', "'", '=', ' ', "\n", "\t", '`', '&', ';', 'x', '<p>', '</p>', '<p title="', '<p title=\'', '<p title=', '<a href="', '<a href=', 'javascript:a()', "java\tscript:a()", '&#106;avascript:a()', '&#x6a', 'java&Tab;script&colon;a()', 'data:text/html,x', '<div ', '</div>', '<table>', '<td>', '<select>', '<option>',
    '<!--', '-->', '--!>', '<!-->', '<!--->', '<!-', '<!', '<?', '</ ', '</>', '<script>', 'a()', '</script>', '</script ', '<script type="application/json">', '<script type=application/ld+json>', '<script/type="application/json">', ' type=x', '{"a":"<b>"}', '<style>', '</style>', '<svg>', '</svg>', '<math>', '<mi>', '<mtext>', '<annotation-xml encoding="text/html">',
    '<foreignObject>', '<desc>', '<img src=x onerror=a()>', ' onerror=a() ', '"onerror=a() ', '/onerror=a()/', '<iframe>', '</iframe>', '<iframe src=', '<iframe srcdoc=x>', '<textarea>', '</textarea>', '<title>', '</title>', '<noscript>', '</noscript>', '<template>', '</template>', '<form action=', '<button formaction=', '<xmp>', '</xmp>',
    '<noembed>', '</noembed>', '<![CDATA[', ']]>', '<animate attributeName=href to=', '<use href=', "\0", "\x0c", "\u{2028}", 'я', '<sx-block type="content" view="a">', '</sx-block>', '<frameset>', '<image ', '<body onload=a()>', '<input autofocus onfocus=a()>'];
$make = function (int $from, int $to) use ($bits): array {
    $list = [];
    for ($j = mt_rand($from, $to); $j > 0; $j--) {
        $list[] = $bits[mt_rand(0, count($bits) - 1)];
    }

    return $list;
};
$cases = [];
$all = 0;
while (count($cases) < (int) ($argv[1] ?? 4000)) {
    $all++;
    if (($argv[3] ?? '') === 'seams') { // готовая страница: блоки вырезаны, стыки закрыты
        $random ??= require __DIR__.'/../engine/seams.php';
        $html = $random->text();
        Executable::added('', $html) === [] && str_contains($html, '<sx-block') and $cases[] = [$random->shown($html), ''];
        continue;
    }
    if (($argv[3] ?? '') === 'directed') { // места, где разбор расходится с браузером, и та же строка на странице
        $random ??= require __DIR__.'/../engine/seams.php';
        $html = $random->directed();
        Executable::added('', $html) === [] and array_push($cases, [$html, ''], [$random->shown($html), '']);
        continue;
    }
    if (($argv[3] ?? '') === 'edit') {
        $was = [...$make(0, 6), ['<script>a()</script>', '<b onclick="a()">x</b>', '<script><!--<script>', '<script>a()', '<svg><script>a()</script>'][mt_rand(0, 4)], ...$make(1, 8)];
        $new = $was;
        array_splice($new, mt_rand(0, count($new)), mt_rand(0, 2), $make(1, 2));
        [$was, $new] = [implode('', $was), implode('', $new)];
        $was !== $new && Executable::added($was, $new) === [] and $cases[] = [$new, $was];
        continue;
    }
    $html = implode('', $make(2, 12));
    Executable::added('', $html) === [] and $cases[] = [$html, ''];
}
$json = json_encode($cases, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR);
echo <<<HTML
<!doctype html><meta charset="utf-8"><title>идёт</title><pre id="log"></pre><iframe id="f"></iframe>
<script>
let hits = 0; window.hit = () => { hits++; };
const cases = $json, bad = [], frame = document.getElementById('f');
const data = /^\\s*(application\\/json|application\\/ld\\+json)\\s*$/i;
const list = doc => [...doc.querySelectorAll('*'), ...[...doc.querySelectorAll('template')].flatMap(t => t.content ? [...t.content.querySelectorAll("*")] : [])].flatMap(e => [
    ...((e.localName === 'script' && !data.test(e.getAttribute('type') || '') && !e.hasAttribute('data-own')) || ['object', 'embed', 'base', 'frame'].includes(e.localName) ? [e.localName + '|' + e.textContent + '|' + [...e.attributes].map(a => a.name + '=' + a.value)] : []),
    ...[...e.attributes].filter(a => /^on/i.test(a.name) || a.name === 'srcdoc' || /^[\\u0000-\\u0020]*(javascript|vbscript|data):/i.test(a.value.replace(/[\\t\\r\\n]/g, '')) && /^(href|src|action|formaction|xlink:href|to|values|from|data)$/i.test(a.name) && !/^data:image\\/(?!svg)/i.test(a.value)).map(a => a.name + '=' + a.value)]);
(async () => {
    for (let i = 0; i < cases.length; i++) {
        const [now, was] = cases[i].map(html => {
            const doc = frame.contentDocument, before = hits;
            doc.open();
            doc.write('<!doctype html><body><script data-own>window.a = () => parent.hit()<\\/script><section>' + html + '</section><footer id="tail" title="конец">1</footer>');
            doc.close();
            return {code: list(frame.contentDocument), hits: hits - before};
        });
        // повтор прежнего кода браузер иногда делает сам, достраивая незакрытую ссылку
        const fresh = now.code.filter(code => !was.code.includes(code));
        if (fresh.length || (cases[i][1] === '' && now.hits)) bad.push([cases[i], fresh]);
        if (i % 200 === 0) { document.title = 'идёт ' + i; await new Promise(r => setTimeout(r)); }
    }
    await new Promise(r => setTimeout(r, 500));
    document.title = bad.length ? 'ПРОПУСКОВ ' + bad.length : 'OK ' + cases.length;
    document.getElementById('log').textContent = document.title + ' (просмотрено $all)\\n' + JSON.stringify(bad.slice(0, 12), null, 1);
})();
</script>
HTML;
