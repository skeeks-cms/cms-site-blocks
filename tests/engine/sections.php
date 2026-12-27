<?php
// Законченный HTML секции, её внешний элемент и стыки соседей. Что браузер читает так же — tests/stand/browser-sections.php.
use skeeks\siteblocks\html\{AuthorHtml, SectionHtml};
use skeeks\siteblocks\security\Executable;

test('sections.good', function () {
    foreach (['', 'текст', '<p>1</p>', '<P>1</p >', "<br><img src=x><hr/>", '<ul><li>1<ul><li>2</li></ul></li></ul>', '<dl><dt>1</dt><dd>2</dd></dl>', '<table><caption>1</caption><colgroup><col></colgroup><thead><tr><th>1</th></tr></thead><tbody><tr><td><p>1</p><table><tr><td>2</td></tr></table></td></tr></tbody></table>',
        '<select><optgroup label=a><option>1</option></optgroup><option>2</option></select>', '<svg viewBox="0 0 1 1"><path d="M0"/><g><a href="/">1</a></g><foreignObject><p>1</p></foreignObject><title>1</title></svg>', '<math><mi><b>1</b></mi><mtext><svg><desc><p>1</p></desc></svg></mtext></math>', '<svg><desc><math><mi><p>1</p></mi></math></desc></svg>', '<style>a>b{}</style>', '<script>if (a<b) { x="</p>" }</script>', '<textarea><b></textarea>', '<!-- <div> -->', '<template><tr><td>1</td></tr></template>',
        '<a href="/">1</a><a href="/">2</a>', '<p title="a>b">1</p>', 'a < b &lt; c', '<h2>1</h2><h3>2</h3>', '<x-card>1</x-card>', '<sx-block type="menu"></sx-block>', '<div><sx-block type="menu"><p>запас</p></sx-block></div>', '<sx-block type="menu"/>', '<noscript><p>1</p></noscript>', '<ul><li><p>1</p></li></ul>', '<button>1</button><form><button>2</button></form>',
        '<table><tbody><sx-block type="content"></sx-block></tbody></table>', "<table>\n<tr>\n<td>1</td>\n</tr>\n</table>", '<datalist><option value="1"></option></datalist>', '<div><p>1</p><div>2</div></div>'] as $html) {
        same(null, (new SectionHtml($html))->error, $html);
    }
});
test('sections.bad', function () {
    foreach (['<div>' => 'html.open', '</div>' => 'html.close', '<b><i>1</b></i>' => 'html.close', '<p>1' => 'html.open', '<li>1' => 'html.open', '<ul><li>1<li>2</li></ul>' => 'html.nested', '<ul><li><b><li>1</li></b></li></ul>' => 'html.nested', '<dl><dt>1<dd>2</dd></dt></dl>' => 'html.nested', '<a><b><a></a></b></a>' => 'html.nested',
        '<form><div><form></form></div></form>' => 'html.nested', '<button><button></button></button>' => 'html.nested', '<nobr><i><nobr></nobr></i></nobr>' => 'html.nested', '<h1><h2>1</h2></h1>' => 'html.nested', '<tr><td>1</td></tr>' => 'html.place', '<table><td>1</td></table>' => 'html.place', '<table>текст</table>' => 'html.place',
        '<table><div>1</div></table>' => 'html.place', '<table><tr><b>1</b></tr></table>' => 'html.place', '<select><div>1</div></select>' => 'html.place', '<option>1</option>' => 'html.place', '<select><option><b>1</b></option></select>' => 'html.place', '<div/>' => 'html.open', '<p/>1' => 'html.open', '<svg/>' => 'html.open', '<svg><path></svg>' => 'html.close',
        '<svg><p>1</p></svg>' => 'html.place', '<svg><style><b></style></svg>' => 'html.place', '<svg><title><p></title></svg>' => 'html.place', '<svg><input></svg>' => 'html.open', '<svg><style/></svg>' => 'html.place', '<svg><mtext><ul></ul></mtext></svg>' => 'html.place', '<math><desc><p>1</p></desc></math>' => 'html.place', '<math><svg><desc><p>1</p></desc></svg></math>' => 'html.place', '<svg><desc><svg><mi><b></b></mi></svg></desc></svg>' => 'html.place', '<math><annotation-xml></annotation-xml></math>' => 'html.place', '<html>' => 'html.place', '<body class=a>' => 'html.place', '</body>' => 'html.close',
        '<plaintext>' => 'html.place', '<image>' => 'html.place', '<frameset></frameset>' => 'html.place', '<!-- a' => 'html.comment', '<!--' => 'html.comment', '<!doctype html>' => 'html.syntax', '<?php ?>' => 'html.syntax', '<![CDATA[1]]>' => 'html.syntax', '</ x>' => 'html.syntax', '<p title="1>2</p>' => 'html.syntax', '<p title="1"">2</p>' => 'html.syntax', '<a<b>1</a<b>' => 'html.syntax',
        '<p' => 'html.syntax', 'a<' => 'html.syntax', 'a</' => 'html.syntax', '<style>a' => 'html.open', '<textarea>' => 'html.open', '<script><!--<script></script>' => 'html.script', '<noscript><p></noscript>' => 'html.open', '<template><b></template>' => 'html.close', "a\0" => 'html.encoding', "\xff" => 'html.encoding', '<sx-block type="menu">' => 'html.open', '</sx-block>' => 'html.close',
        '<sx-block type="a"><sx-block type="b"></sx-block></sx-block>' => 'block.nested', '<div><sx-block type="a"></div></sx-block>' => 'block.fallback', '<sx-block type="a"><b></sx-block></b>' => 'block.fallback', 'a<<sx-block type="a"></sx-block>' => 'html.syntax'] as $html => $code) {
        same($code, (new SectionHtml($html))->error[0] ?? null, $html);
    }
    same(3, (new SectionHtml("<div>\n1\n</p></div>"))->error[2], 'строка');
    same('html.depth', (new SectionHtml(str_repeat('<div>', 150).str_repeat('</div>', 150)))->error[0]);
    // заголовок в заголовке под третьим: лишний закрывающий тег закрыл бы верхний, а с ним и всё, что между ними
    foreach (['<h6><div><h6><h6>1</h6></h6></div></h6>', '<h1><span><h2><h3></h3></h2></span></h1>', '<section data-part="q"><span hidden><article class="q"><!---><h6 hidden><style>.a>b{}</style><div title=">"><desc><main><!--><h6><h6 title=">"><!-- x --!></h6></h6></main><!---></desc><h1 class="q"></h1></div></h6></article></span></section>'] as $html) {
        same('html.nested', (new SectionHtml($html, false))->error[0] ?? null, $html);
    }
    // часть таблицы внутри чужого тега посреди неё: браузер закрывает не то, что закрыл автор
    foreach (['<table><colgroup><b><marquee><tfoot></tfoot></marquee></b></colgroup></table>', '<table><colgroup><main><tbody><tr><th></th></tr></tbody></main></colgroup></table>', '<div><td>1</td></div>'] as $html) {
        same('html.place', (new SectionHtml($html, false))->error[0] ?? null, $html);
    }
    // готовому HTML с данными записи прощается то, что соседей не меняет
    foreach (['<table>текст</table>', '<table><div>1</div><tr><td>1</td></tr></table>', '<h1><h2>1</h2></h1>'] as $html) {
        ok((new SectionHtml($html))->error !== null && (new SectionHtml($html, false))->error === null, $html);
    }
});
test('sections.mark', function () {
    $mark = fn (string $html, array $values, ?string $code = null) => SectionHtml::mark($html, (new SectionHtml($html))->root($code), $values);
    same('<section data-part="a" class="b">1</section>', $mark('<section class="b">1</section>', ['data-part' => 'a']));
    same('<section data-part="a" id=b>1</section>', $mark('<section data-part="a" id=b>1</section>', ['data-part' => 'a']), 'то же значение — ни байта');
    same('<section data-part="&lt;&quot;&#039;" >1</section>', $mark('<section data-part=x>1</section>', ['data-part' => '<"\'']));
    same(null, $mark('<section data-part=x title=y>1</section>', ['data-part' => null]) === '<section  title=y>1</section>' ? null : 'признак не убран');
    foreach (['<p>1</p>', '<div>1</div>2', '<sx-block type="a"></sx-block>', '', '<!-- a -->', '<style>a{}</style>', '<form></form>', '<div>1</div><div>2</div>', '<a href=x>1</a>'] as $html) {
        same(null, (new SectionHtml($html))->root(), $html);
    }
    same('ul', (new SectionHtml('<ul data-part="x"><li>1</li></ul>'))->root('x')['name']);
    same(null, (new SectionHtml('<ul data-part="x"><li>1</li></ul>'))->root('y'));
    same(null, (new SectionHtml('<script data-part="x"></script>'))->root('x'), 'скрипт секцией не бывает');
    foreach ([' <!-- a --> ' => true, '' => true, "\n" => true, '<b></b>' => false, "\u{a0}" => false, '<!-- a -->1' => false, '<br>' => false] as $html => $blank) {
        same($blank, SectionHtml::isBlank((string) $html), "пусто: $html");
    }
});
test('sections.seams', function () {
    // случайные соседи: в каждом кода нет — нет и на странице; код каждой на странице тот же, что в ней самой
    $random = require __DIR__.'/seams.php';
    mt_srand(20261227);
    $print = fn (string $html, string $code) => ($root = ($section = new SectionHtml($html))->root($code)) ? SectionHtml::mark($html, $root, ['data-part' => $code, 'id' => $code, 'data-common' => 'Вопрос "посетителя" <b>?']) : "<section data-part=\"$code\" id=\"$code\">$html</section>";
    $good = [];
    $until = microtime(true) + 12;
    while (count($good) < 1500 && microtime(true) < $until) {
        $html = mt_rand(0, 2) ? $random->text() : (mt_rand(0, 1) ? $random->directed() : $random->edit()[0]);
        (new SectionHtml($html))->error === null and $good[] = $html;
    }
    ok(count($good) >= 700, 'законченных набралось '.count($good));
    $dirty = 0;
    for ($i = 0; $i < 3000; $i++) {
        $own = [];
        $page = $shown = '';
        for ($k = 0; $k < 3; $k++) {
            $html = $good[mt_rand(0, count($good) - 1)];
            array_push($own, ...Executable::find($html));
            $page .= $print($html, "s$k");
            $shown .= $print($random->shown($html), "s$k");
        }
        $found = Executable::find($page);
        sort($own);
        sort($found);
        same($own, $found, $page);
        $dirty += (bool) $own;
        $own or same([], Executable::find($shown), "готовая страница: $shown");
        same(null, (new SectionHtml($page, false))->error, $page);
    }
    ok($dirty > 100, "с кодом: $dirty");
});
