<?php
// Что в HTML автора выполняет код. Рядом с каждым обходом — запись, которая кода не выполняет: её отказывать незачем.
use skeeks\siteblocks\security\Executable;

$runs = [
    'script' => '<script>a()</script>', 'script.src' => '<SCRIPT/x src=/a.js></SCRIPT >', 'script.module' => '<script type="module">a</script>', 'script.map' => '<script type="importmap">{}</script>', 'script.rules' => '<script type=speculationrules>{}</script>',
    'script.unknown' => '<script type="text/template">x</script>', 'script.mark' => '<script type="text/sx-page" src="/uploads/a.js" integrity="x"></script>', 'script.type.twice' => '<script type="text/javascript" type="application/json">a()</script>',
    'script.type.params' => '<script type="application/json;x">a()</script>', 'script.open' => 'x<script>a()', 'script.double' => '<script type="application/json"><!--<script></script>-->a()</script>', 'script.json.markup' => '<svg><script type="application/json"><img src=x onerror=a()></script></svg>',
    'on' => '<img src=x onerror=a()>', 'on.upper' => '<IMG SRC=x OnError="a()">', 'on.slash' => '<img/src="x"/onerror=a()>', 'on.newline' => "<img src=x\nonerror\n=\na()>", 'on.unknown' => '<p ontoggle=a()>',
    'href' => '<a href="javascript:a()">x</a>', 'href.entity' => '<a href="&#106;avascript&colon;a()">x</a>', 'href.entity.bare' => '<a href="&#0000106avascript:a()">x</a>', 'href.hex' => '<a href="&#x6A&#x61vascript:a()">x</a>', 'href.tab' => "<a href=\"java\tscr\nipt:a()\">x</a>", 'href.tab.entity' => '<a href="java&Tab;script&NewLine;:a()">x</a>',
    'href.space' => '<a href=" &#1; javascript:a()">x</a>', 'vbscript' => '<a href=vbscript:a>x</a>', 'formaction' => '<button formaction="javascript:a()">x</button>', 'action' => '<form action=javascript:a()>', 'xlink' => '<svg><a xlink:href="javascript:a()">x</a></svg>',
    'animate' => '<svg><a><animate attributeName="href" values="x;javascript:a()"/>x</a></svg>', 'set' => '<svg><set attributeName=href to="&#106;avascript:a()"/></svg>', 'data' => '<iframe src="data:text/html,<script>a()</script>"></iframe>', 'data.iframe.image' => '<iframe src="data:image/svg+xml,x"></iframe>', 'data.use' => '<svg><use href="data:image/svg+xml,x#a"/></svg>',
    'srcdoc' => '<iframe srcdoc="x"></iframe>', 'base' => '<base href=//x>', 'object' => '<object data=/a></object>', 'embed' => '<embed src=/a>', 'refresh' => '<meta http-equiv=refresh content="0;url=javascript:a()">', 'meta.csp' => '<meta http-equiv="Content-Security-Policy" content="x">',
    'style.svg' => '<svg><style><img src=x onerror=a()></style></svg>', 'noscript' => '<noscript><p title="</noscript><img src=x onerror=a()>">', 'textarea' => '<textarea></textarea><img src=x onerror=a()>', 'title.svg' => '<svg><title><img src=x onerror=a()></title></svg>',
    'open.tag' => '<p title="x', 'open.quote' => '<p title="x>y</p>', 'open.comment' => '<!-- x', 'open.after' => '<style>a{}</style><!-- x', 'open.style' => '<style>a{}', 'comment.short.bang' => '<!---!>x', 'comment.bang' => '<!-- --!><img src=x onerror=a()>-->', 'comment.short' => '<!--><img src=x onerror=a()>-->', 'comment.dash' => '<!---><img src=x onerror=a()>-->',
    'seam.off' => '<<sx-block type="contacts" until="2020-01-01"></sx-block>script>a()</script>', 'seam.fallback' => '<<sx-block type="нет">script>a()</sx-block></script>', 'seam.image' => '<<sx-block type="contacts" until="2020-01-01"></sx-block>img src=x onerror=a()>', 'seam.inside' => '<sx-block type="нет">x<</sx-block>script>a()</script>',
    'seam.around' => '<sx-block type="нет"><svg></sx-block><b>x</b>', 'seam.wake' => '<svg><sx-block type="нет"></svg></sx-block><b>x</b></svg>', 'end.less' => 'x<', 'cdata.quote' => '<![CDATA[ a > <p title=" ]]><img src=x onerror=a()>">x</p>',
    'vt.style' => "<style></style\x0B><p title=\"</style><img src=x onerror=a()>\">x</p>", 'vt.textarea' => "<textarea></textarea\x0B><p title=\"</textarea><img src=x onerror=a()>\">x</p>", 'vt.json' => "<script type=\"application/json\"></script\x0B><p title=\"</script><img src=x onerror=a()>\">x</p>",
    'cut.iframe' => '<iframe src data-sx-item="x"=javascript:a()></iframe>', 'cut.a' => '<a href data-sx-list=\'\'=javascript:a()>x</a>', 'name.equals' => '<p =x>y</p>',
    'cdata' => '<![CDATA[><img src=x onerror=a()>]]>', 'bogus' => '<?x ><img src=x onerror=a()>?>', 'quote.name' => '<p title="a"onerror=a()>', 'plaintext' => '<plaintext>x', 'template' => '<template><img src=x onerror=a()></template>', 'svg.script.short' => '<svg><script href="data:,a()"/></svg>',
];
$quiet = ['text' => 'onclick="a()" javascript:a()', 'link' => '<a href="/x?u=javascript:a()" title="про onclick">x</a>', 'json' => '<script type="application/ld+json">{"a":"b"}</script>', 'json.case' => '<script type=" Application/JSON ">{}</script>', 'comment' => '<!-- <script>a()</script> -->', 'image' => '<img src="data:image/png;base64,AA==" alt="a > b">',
    'style' => '<style>a{color:red}</style><p style="color:red">x</p>', 'form' => '<form action="/x"><input name=on></form>', 'block' => '<sx-block type="content" view="a"></sx-block>', 'block.less' => 'a < <sx-block type="content" view="a">нет 1 < 2 <table><tr><td><svg><path d="M0"/></svg></td></tr></table></sx-block>', 'iframe' => '<iframe src="https://maps.example/x"></iframe>', 'less' => 'a < b и <3', 'textarea' => '<textarea>1 < 2</textarea>'];
foreach ($runs as $name => $html) {
    test("runs.$name", fn () => ok(Executable::added('', "<p>до</p>$html") !== [], $html));
}
test('runs.not', function () use ($quiet) {
    foreach ($quiet as $name => $html) {
        same([], Executable::added('', "<p>до</p>$html<p>после</p>"), "$name: $html");
    }
});
test('runs.beside', function () {
    // уже стоящий скрипт правке рядом не мешает; тронули его — добавили
    $page = '<h1>A</h1><script>go(1)</script><a onclick="x()">b</a><script>go(1)</script>';
    foreach ([str_replace('<h1>A', '<h1>Б', $page), '<script>go(1)</script><script>go(1)</script><a onclick="x()">b</a><h1>A</h1>', '<h1>A</h1><script>go(1)</script>', '', '<h1>A</h1><!-- <script>go(1)</script> -->'] as $new) {
        same([], Executable::added($page, $new), $new);
    }
    foreach ([str_replace('go(1)</script><a', 'go(2)</script><a', $page), $page.'<script>go(1)</script>', str_replace('x()', 'y()', $page), str_replace('<script>', '<script async>', $page)] as $new) {
        ok(Executable::added($page, $new) !== [], $new);
    }
    ok(Executable::added('<!-- <script>a()</script> -->', '<script>a()</script>') !== [], 'раскомментирован');
    ok(Executable::added('<p title="<script>a()</script>">x</p>', '<p title=""><script>a()</script>">x</p>') !== [], 'вышел из атрибута');
    // двойное «<!--<script>»: текст, который браузер считает продолжением скрипта, правкой рядом не считается
    ok(Executable::added('<script><!--<script>x</script>ТЕКСТ</script>', '<script><!--<script>x</script>evil()</script>') !== [], 'продолжение скрипта');
});
test('runs.around', function () {
    // обёртка, которая оживляет код, стоявший текстом, — тоже добавление; картинка SVG рядом со скриптом — нет
    foreach (['<template><img src=x onerror=a()></template>' => '<img src=x onerror=a()>', '<svg><script>a()</script></svg>' => '<script>a()</script>', '<select><script>a()</script></select>' => '<script>a()</script>', '<script>a(1 < b)</script>' => '<svg><script>a(1 < b)</script></svg>', '<script>a()' => '<script>a()</script>', '<svg><script>a()</script></svg>' => '<svg><p><script>a()</script></svg>'] as $was => $new) {
        ok(Executable::added($was, $new) !== [], "$was → $new");
    }
    // запасной текст виден, только когда блока нет: вынести код из него или сменить его блок — показать код заново
    $hidden = '<sx-block type="contacts" view="a"><script>a()</script></sx-block>';
    foreach (['<script>a()</script>', str_replace('"a"', '"нет"', $hidden), str_replace('"a"', '"a"/', $hidden)] as $new) {
        ok(Executable::added($hidden, $new) !== [], $new);
    }
    // запасной текст открывает чужое окружение: всё, что дальше, стоит вместе с ним
    $opens = '<sx-block type="нет"><template></sx-block>';
    ok(Executable::added("$opens<b>x</b>", "$opens<b>y</b>") !== [], 'правка за ним');
    same([], Executable::added($hidden, "<p>x</p>$hidden<p>y</p>"));
    same([], Executable::added('<h1>A</h1><script>a()</script>', '<svg viewBox="0 0 1 1"><path d="M0"/></svg><table><tr><td>1</td></tr></table><select><option>1</select><textarea>x</textarea><script>a()</script>'));
});
test('seams.random', function () {
    // кода нет в тексте — нет и на странице, как бы ни срослись куски вокруг блоков и признаков
    $random = require __DIR__.'/seams.php';
    mt_srand((int) (getenv('SX_SEED') ?: 11));
    for ($i = $quiet = 0; $i < 30000; $i++) {
        $html = $random->text();
        if (Executable::added('', $html) === []) {
            $quiet++;
            same([], Executable::added('', $page = $random->shown($html)), "$html\n=> $page");
        }
    }
    ok($quiet > 3000, "проверено $quiet");
});
test('seams.edit', function () {
    // правка, в которой разбор нового не увидел, не оживляет на странице стоявший код
    $random = require __DIR__.'/seams.php';
    mt_srand((int) (getenv('SX_SEED') ?: 12));
    for ($i = $quiet = 0; $i < 30000; $i++) {
        [$was, $new] = $random->edit();
        if ($was !== $new && Executable::added($was, $new) === []) {
            $quiet++;
            same([], Executable::added($random->shown($was), $random->shown($new)), "$was\n=> $new\n=> ".$random->shown($new));
        }
    }
    ok($quiet > 3000, "проверено $quiet");
});
test('seams.directed', function () {
    // перебор по местам, где разбор расходится с браузером: концы тегов с необычными пробелами, признаки между именем и значением
    $random = require __DIR__.'/seams.php';
    mt_srand((int) (getenv('SX_SEED') ?: 13));
    for ($i = $quiet = 0; $i < 30000; $i++) {
        $html = $random->directed();
        if (Executable::added('', $html) === []) {
            $quiet++;
            same([], Executable::added('', $page = $random->shown($html)), "$html\n=> $page");
        }
    }
    ok($quiet > 1500, "проверено $quiet");
});
test('runs.hostile', function () {
    // текст, который пишут, чтобы занять сервер: время растёт вместе с размером, сверх предела — исполняемое
    foreach (['<svg>', '<table>', '<svg><p>', '<p onclick=a()>', '<<sx-block type="net">', '<sx-block type="net"></sx-block>', '<sx-block type="net"><b data-sx-item onclick=a>', '<title><textarea>', '<!--', '<style></style>', '<svg><style><b></style>', '<script>a</script>', '<', '</', '<a b=', '<![CDATA[', '&#1'] as $piece) {
        $html = str_repeat($piece, intdiv(400000, strlen($piece)));
        memory_reset_peak_usage();
        [$time, $memory] = [microtime(true), memory_get_usage()];
        Executable::added('', $html);
        Executable::added("<b>$html", "<i>$html");
        $time = microtime(true) - $time;
        ok($time < 1.6, sprintf('%s: %.1f с', $piece, $time));
        ok(memory_get_peak_usage() - $memory < 60 << 20, "$piece: память ".((memory_get_peak_usage() - $memory) >> 20).' МБ');
    }
    ok(Executable::added('', str_repeat('<svg>', 200).'<b>x</b>') !== [], 'глубже предела');
    ok(Executable::added('', '<p '.implode(' ', array_map(fn ($i) => "a$i", range(1, 5000))).' onclick=a()>') !== [] && Executable::added('', '<p '.implode(' ', array_map(fn ($i) => "a$i", range(1, 5000))).'>') !== [], 'атрибутов больше предела');
});
test('runs.big', function () {
    // обычная большая страница: ни отказа, ни памяти на все её теги сразу
    $html = str_repeat("<div class=\"row\"><p>Текст &amp; <a href=\"/a\">ссылка</a></p><table><tr><td>1</td></tr></table><svg viewBox=\"0 0 1 1\"><path d=\"M0\"/></svg></div>\n", 13000);
    memory_reset_peak_usage();
    $memory = memory_get_usage();
    same([], Executable::added('', $html));
    ok(memory_get_peak_usage() - $memory < 12 << 20, 'память '.((memory_get_peak_usage() - $memory) >> 20).' МБ на '.(strlen($html) >> 20).' МБ текста');
});
test('runs.css', function () {
    same([], Executable::added('', 'a{content:"<script>"}', 'css_code'));
    ok(Executable::added('a{}', 'a{}</style><script>a()</script>', 'css_code') !== [] && Executable::added('a{}', "a{}</STYLE\n><img src=x onerror=a()>", 'css_code') !== [], 'выход из стилей темы');
    same([], Executable::added('a{}</style><script>a()</script>', 'b{}</style><script>a()</script>', 'css_code'), 'который уже стоял');
});
