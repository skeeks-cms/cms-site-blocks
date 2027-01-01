<?php
// Разбор HTML автора, служебные признаки, чистка полей: без сайта и базы.
use skeeks\siteblocks\html\{AuthorHtml, BlockTag, HtmlCleaner, HtmlLexer, Markup, OpenForm, TemplateBlocks};

/** Куски — строкой, блоки — [параметры, запасной текст]. */
function pieces(string $html): array
{
    return array_map(fn ($part) => $part instanceof BlockTag ? [$part->attributes, $part->fallback] : $part, AuthorHtml::split($html));
}
const BLOCK = '<sx-block type="menu"></sx-block>';

// --- лексер ничего не теряет
test('lexer.whole', function () {
    foreach (['', 'a', '<', '</', '<!', '<b', '<b a', '<b a=', '<b a="', '<b a="x', '</b', '<!--', '<!-- x', '<script>', '<script>x</scrip', '<?php', 'a<b>c</b><!-- d --><br/>1 < 2 <3 </ x></3>', "<a\n href='1'\t>\r\n", '<plaintext>x</plaintext>', '<b a=1/>x', '<b / a>'] as $html) {
        $at = 0;
        foreach (HtmlLexer::tokens($html) as $token) {
            same($at, $token['start'], "разрыв в $html");
            ok($token['end'] > $token['start'], "пустой кусок в $html");
            $at = $token['end'];
        }
        same(strlen($html), $at, "конец $html");
    }
    mt_srand(7);
    for ($i = 0; $i < 3000; $i++) {
        $html = '';
        for ($j = mt_rand(1, 14); $j > 0; $j--) {
            $html .= ['<', '>', '/', '"', "'", '=', ' ', 'b', 'script', '<sx-block', '</sx-block>', '<!--', '-->', 'data-sx-item', 'x', "\n", '<b ', '<style>', '</style>'][mt_rand(0, 18)];
        }
        $at = 0;
        foreach (HtmlLexer::tokens($html) as $token) {
            same($at, $token['start'], $html);
            $at = $token['end'];
        }
        same(strlen($html), $at, $html);
    }
});

// --- где блок, а где нет
test('split.plain', function () {
    foreach (['<p>1</p>', "<b\r\n>x</B >&nbsp;<!-- --><script>if(a<b){}</script>", 'data-sx-other', '<b data-sx-toggle="1">'] as $html) {
        same([$html], pieces($html));
    }
    same([], pieces(''));
});
test('split.block', function () {
    same(['<p>', [['type' => 'content', 'limit' => '3'], 'нет'], '</p>'], pieces('<p><sx-block type="content" limit=3>нет</sx-block></p>'));
    same([[['type' => 'a"b', 'view' => '1'], '']], pieces("<SX-Block TYPE='a&quot;b' view=1 type=2 ></SX-BLOCK >"), 'регистр, сущности, повтор атрибута');
    same([[['type' => 'menu'], ''], 'x'], pieces('<sx-block type="menu"/>x'), 'закрыт сразу');
    same([[['type' => 'menu'], ''], 'x', [['type' => 'contacts'], 'y']], pieces('<sx-block type="menu">x<sx-block type="contacts">y</sx-block>'), 'первый не закрыт');
    foreach (['data-sx-item="5"', "DATA-SX-BLOCK='content:x'", 'data-sx-list'] as $mark) {
        same([[['type' => 'menu'], '<b>1</b>']], pieces("<sx-block type=\"menu\"><b $mark>1</b></sx-block>"), "признак в запасном тексте: $mark");
    }
});
foreach ([
    'comment' => '<!-- > '.BLOCK.' -->', 'script' => '<script>var x = \''.BLOCK.'\'</script>', 'style' => '<style>'.BLOCK.'</style>', 'textarea' => '<textarea>'.BLOCK.'</textarea>',
    'title' => '<title>'.BLOCK.'</title>', 'noscript' => '<noscript>'.BLOCK.'</noscript>', 'attribute' => '<b title="> '.str_replace('"', "'", BLOCK).'">', 'escaped' => htmlspecialchars(BLOCK),
    'other-name' => '<sx-blocks type="menu"></sx-blocks>', 'open-end' => '<sx-block type="menu"', 'unclosed-comment' => '<!-- '.BLOCK, 'unclosed-script' => '<script>'.BLOCK,
] as $id => $html) {
    test("split.not.$id", fn () => same([$html], pieces($html)));
}

// --- служебные признаки
test('reserved.author', function () {
    same('<div class="a">x</div>', AuthorHtml::withoutReserved('<div class="a" data-sx-block="content:x">x</div>'));
    same('<div id="1">', AuthorHtml::withoutReserved('<div data-sx-item="5"id="1">'), 'без пробелов');
    same('<div>', AuthorHtml::withoutReserved("<div\nDATA-SX-Item = 5 data-sx-list data-sx-block='a>b'>"));
    same('<div', AuthorHtml::withoutReserved('<div data-sx-item="content_element:90'), 'тег не закончен: его закроет страница');
    same('<br>', AuthorHtml::withoutReserved('<br data-sx-item=1/>'), '«1/» — значение без кавычек');
    foreach (['<b title="data-sx-item=1">', '<!-- <b data-sx-item="1"> -->', '<script>x = "<b data-sx-item=1>"</script>', 'data-sx-item="1"', '<b data-sx-items="1" data-sx-="2">'] as $html) {
        same($html, AuthorHtml::withoutReserved($html));
    }
    same(['<i>1</i>', [['type' => 'menu', 'data-sx-item' => '1'], ''], '<i>2</i>'], pieces('<i data-sx-item=1>1</i><sx-block type="menu" data-sx-item="1"></sx-block><i data-sx-block="x">2</i>'));
});
test('mark.item', function () {
    $mark = fn (string $html) => Markup::mark($html, ['data-sx-item' => 'tree:5'], ['data-sx-list' => '']);
    $a = ' data-sx-item="tree:5"';
    same("<li$a class=\"x\"><b>1</b><br></li>", $mark('<li class="x"><b>1</b><br></li>'));
    same("<!-- 1 --><img$a src=\"1\">\n", $mark("<!-- 1 --><img src=\"1\">\n"));
    $wrapped = fn (string $html) => same("<span$a data-sx-list style=\"display:contents\">$html</span>", $mark($html), $html);
    foreach (['<dt>1</dt><dd>2</dd>', 'текст', '<b>1</b> текст', '<b>1', '<b><i>1</b></i>', '</b>', '', '<sx-abc-0></sx-abc-0>'] as $html) {
        $wrapped($html);
    }
    same("<tr$a><td>1</td></tr><tr$a><td>2</td></tr>", $mark('<tr><td>1</td></tr><tr><td>2</td></tr>'), 'в таблице обёртку ставить нельзя');
    // «/» закрывает тег в SVG и MathML, а у обычного тега браузер его не замечает.
    foreach (['<a><svg><path d="M5"/><g><circle r="1"/></g></svg>x</a>' => '<a data-sx-item="tree:5">', '<svg/>' => '<svg data-sx-item="tree:5"/>', '<p><math><mspace/></math></p>' => '<p data-sx-item="tree:5">', '<b><svg><foreignObject><i><br/></i></foreignObject><path/></svg></b>' => '<b data-sx-item="tree:5">',
        '<a><i/></a>' => '<span data-sx-item="tree:5"', '<a><svg><foreignObject><i/></foreignObject></svg></a>' => '<span data-sx-item="tree:5"', '<a><svg><path></svg></a>' => '<span data-sx-item="tree:5"', '<path/>' => '<span data-sx-item="tree:5"', '<a><svg/><path/></a>' => '<span data-sx-item="tree:5"'] as $html => $start) {
        ok(str_starts_with($mark($html), $start), "$html: ".$mark($html));
    }
    same('<b data-sx-item="&quot;&gt;&lt;i&gt;">1</b>', Markup::mark('<b>1</b>', ['data-sx-item' => '"><i>']));
});
test('mark.list', function () {
    $place = '<sx-abc-items></sx-abc-items>';
    $icon = '<svg viewBox="0 0 1 1"><path d="M5"/></svg>';
    same("<div><h2>1</h2><ul data-sx-list class=\"a\">$place</ul></div>", Markup::markParent("<div><h2>1</h2><ul class=\"a\">$place</ul></div>", $place, ['data-sx-list' => '']));
    same(null, Markup::markParent("<h2>1</h2>$place", $place, ['data-sx-list' => '']));
    same("<div data-sx-list>$icon$place</div>", Markup::markParent("<div>$icon$place</div>", $place, ['data-sx-list' => '']), 'значок перед списком');
    same('<ul></ul>', Markup::markParent('<ul></ul>', $place, ['data-sx-list' => '']) ?? '<ul></ul>');
});

// --- чистка HTML-полей
/** Как браузер: после чистки за полем стоит страница, и она цела. */
function closed(string $html): string
{
    $clean = HtmlCleaner::clean($html);
    $stack = [];
    foreach (HtmlLexer::tokens($clean.'<main id="after">') as $token) {
        ok($token['type'] !== 'other', "$html => $clean");
        if ($token['type'] === 'open' && !in_array($token['name'], ['br', 'img', 'hr', 'col', 'source', 'track', 'wbr'], true)) {
            $stack[] = $token['name'];
        } elseif ($token['type'] === 'close') {
            same(array_pop($stack), $token['name'], "$html => $clean");
        }
    }
    same(['main'], $stack, "$html => $clean");

    return $clean;
}
test('clean.closed', function () {
    foreach (['<p>1', '<b><i>1</b></i>', '<div class="a>1', "<a href='x>1</a>", '</div></div></section>1', '<!-- 1', '<table><tr><td>1', '<ul><li>1<li>2', '<b title=">1</b>', '<', '<b', '</', '<p <b>1', '<![CDATA[ <b> ]]>', '<?php <b>', '<style>a', '<script>1', '<textarea>1', '<svg><style><b>', str_repeat('<div>', 3000).'1'] as $html) {
        closed($html);
    }
    same('<p>1</p>2', closed('<p>1</p></div>2'));
    same('<ul><li>1</li><li>2</li></ul>', closed('<ul><li>1<li>2</ul>'));
    mt_srand(11);
    for ($i = 0; $i < 1500; $i++) {
        $html = '';
        for ($j = mt_rand(1, 16); $j > 0; $j--) {
            $html .= ['<', '>', '/', '"', "'", '=', ' ', '<p>', '</p>', '<b title="', '<a href=\'', '</div>', '<table>', '<td>', '<li>', '<!--', '-->', '<script>', '</script>', '<style>', 'x', '&', '&lt;', '<svg>', '<sx-block type=menu>', "\0", '<textarea>', '<iframe src=//a.ru>', '<img src=x onerror=alert(1)>', 'я'][mt_rand(0, 29)];
        }
        $clean = closed($html);
        foreach (HtmlLexer::tokens($clean) as $token) {
            ok(!preg_match('~^(script|style|svg|sx-|textarea)~', $token['name'] ?? ''), "$html => $clean");
            foreach ($token['attributes'] ?? [] as $attribute) {
                ok(!str_starts_with($attribute['name'], 'on'), "$html => $clean");
            }
        }
    }
});
test('clean.dangerous', function () {
    foreach (['<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '<a href="javascript:alert(1)">1</a>', "<a href=\"java\nscript:alert(1)\">1</a>", '<a href="&#106;avascript:alert(1)">1</a>', '<svg onload=alert(1)>', '<math><mi xlink:href="javascript:alert(1)">', '<iframe src="javascript:alert(1)"></iframe>',
        '<iframe src="/admin?name=evil"></iframe>', '<iframe srcdoc="<script>alert(1)</script>"></iframe>', '<form action="javascript:alert(1)"><button>1</button></form>', '<b style="background:url(javascript:alert(1))">1</b>', '<object data="x"></object>', '<base href="//evil">', '<meta http-equiv="refresh" content="0;url=//evil">', '<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>'] as $html) {
        ok(!preg_match('~script|alert|onerror|onload|srcdoc|evil|<iframe|<form|<object|<base|<meta~i', closed($html)), $html.' => '.closed($html));
    }
    same('<img>', closed('<img srcset="a.jpg 1x, javascript:x 2x">'));
});
test('clean.kept', function () {
    foreach (['<h2 id="a" class="b">Заголовок &amp; «текст»</h2><p style="text-align: center">1<br>2</p>', '<table class="t"><tbody><tr><td colspan="2">1</td></tr></tbody></table>', '<a href="/a?b=1&amp;c=2" target="_blank" rel="nofollow">1</a>', '<img src="/i.jpg" alt="&quot;1&quot;" loading="lazy">',
        '<iframe src="https://rutube.ru/play/embed/1" width="560" allowfullscreen="allowfullscreen"></iframe>', '<video src="/v.mp4" controls="controls"></video>', '<img src="data:image/png;base64,AAAA">', '😀 текст'] as $html) {
        same($html, closed($html));
    }
    foreach (['/admin', 'player.html', '', '?a=1', 'https:/a.ru', 'http://', 'about:blank'] as $src) {
        same('', closed("<iframe src=\"$src\"></iframe>"), "рамка без внешнего адреса: $src");
    }
    same('1 &lt; 2 &amp; 3', closed('1 < 2 & 3'));
    foreach (['<p>от <5 до 7</p><p>1</p>' => '<p>от &lt;5 до 7</p><p>1</p>', '<p>x <= y</p><b>1</b>' => '<p>x &lt;= y</p><b>1</b>', 'а <я' => 'а &lt;я', 'a<' => 'a&lt;', '<<b>1</b>' => '&lt;<b>1</b>', '<p title="1 < 2">1</p>' => '<p title="1 &lt; 2">1</p>'] as $html => $clean) {
        same(html_entity_decode($clean), html_entity_decode(closed($html)), 'знак «меньше» и текст после него на месте');
    }
    same('<b>1</b>текст', closed('<b>1</b><custom-tag>текст</custom-tag>'));
});
test('clean.block', function () {
    // блок и служебный признак в тексте записи в список не попадают
    same('<p>1</p>', closed('<p data-sx-item="tree:1">1'.BLOCK.'</p>'));
});

// --- блоки в шаблоне
test('template.blocks', function () {
    $found = TemplateBlocks::extract("<div {% if a > '\"' %}class=\"x\"{% endif %}>\n<sx-block type=\"menu\"\n view=\"a\">нет</sx-block>{{ b | default: '<sx-block>' }}</div>", 'abc');
    same("<div {% if a > '\"' %}class=\"x\"{% endif %}>\n<sx-abc-0\n></sx-abc-0>{{ b | default: '<sx-block>' }}</div>", $found->source, 'строк столько же');
    same([['type' => 'menu', 'view' => 'a'], 'нет'], [$found->blocks[0]->attributes, $found->blocks[0]->fallback]);
    same(['<div>', $found->blocks[0], '<sx-block type="contacts"></sx-block><sx-xyz-0></sx-xyz-0></div>'], $found->split('<div><sx-abc-0></sx-abc-0><sx-block type="contacts"></sx-block><sx-xyz-0></sx-xyz-0></div>'), 'чужая метка и блок из данных — текст');
});
test('template.dynamic', function () {
    foreach (['<sx-block type="{{ item.name }}"></sx-block>', '<sx-block {% if a %}type="menu"{% endif %}></sx-block>', '<sx-block type="menu">{{ item.name }}</sx-block>'] as $source) {
        try {
            TemplateBlocks::extract($source, 'abc');
        } catch (skeeks\siteblocks\template\TemplateError $error) {
            same('block.dynamic', $error->issueCode);
            continue;
        }
        throw new Exception("не отказано: $source");
    }
});

// --- стили шаблона
use skeeks\siteblocks\css\CssCheck;
test('css.good', function () {
    foreach (['', '.a{color:red}', "@media (width < 600px) and (min-width: 10px) {\n .a > b::before { content: \"\\201C\"; }\n}", '.w-1\/2{width:50%}', '.a{background:url(/uploads/a.png) no-repeat, url("/i.svg#x"), url( \'data:image/png;base64,AA==\' )}', '.a{mask:url(#m)}', '@font-face{font-family:x;src:url(/uploads/x.woff2) format("woff2")}',
        '.a{background:image-set("/a.png" 1x, "/b.png" 2x type("image/png"))}', ':root{--x:calc((1px + 2px) * 3)}', '/* @import "x"; url(//evil) } */ .a{}', '.a{background:url(/**//b.png)}', '.a[data-x="http://a.ru"]{color:red}', '.a{content:"https://a.ru"}', '@supports (display:grid){.a{}}', '.a{transition:all .2s;margin:-1px}'] as $css) {
        same(null, CssCheck::error($css), $css);
    }
});
foreach ([
    'import' => ['css.import', '@import "/a.css";'], 'import-case' => ['css.import', '@ImPoRt url(/a.css);'], 'import-escape' => ['css.import', '@\69mport "/a.css";'], 'import-escape2' => ['css.import', '@i\6d port "/a.css";'], 'charset' => ['css.import', '@charset "utf-7";'],
    'url' => ['css.url', '.a{background:url(https://evil.test/x)}'], 'url-double' => ['css.url', '.a{background:url(//evil.test/x)}'], 'url-quoted' => ['css.url', '.a{background:url( "//evil.test/x" )}'], 'url-escape-name' => ['css.url', '.a{background:\75rl(//evil.test/x)}'], 'url-escape' => ['css.url', '.a{background:url(\2f\2f evil.test/x)}'],
    'url-escape-quoted' => ['css.url', '.a{background:url("/\2f evil.test/x")}'], 'url-backslash' => ['css.url', '.a{background:url("/\\\\evil.test/x")}'], 'url-tab' => ['css.url', ".a{background:url(\"/\t/evil.test\")}"], 'url-continued' => ['css.url', ".a{background:url(\"/\\\n/evil.test\")}"], 'url-relative' => ['css.url', '.a{background:url(a.png)}'], 'url-js' => ['css.url', '.a{background:url("javascript:alert(1)")}'],
    'url-html' => ['css.url', '.a{background:url("data:text/html,1")}'], 'url-var' => ['css.url', ':root{--x:url(//evil.test)}'], 'image-set' => ['css.url', '.a{background:image-set("//evil.test/x" 1x)}'], 'image-set-webkit' => ['css.url', '.a{background:-webkit-image-set("//evil.test/x" 1x)}'], 'image' => ['css.url', '.a{background:image("https://evil.test")}'], 'src' => ['css.url', '.a{background:src("//evil.test/x")}'],
    'image-set-var' => ['css.url', '.a{--x:"//evil.test/a";background:image-set(var(--x) 1x)}'], 'image-set-env' => ['css.url', '.a{background:-webkit-image-set(env(x, "//evil.test") 1x)}'], 'image-set-attr' => ['css.url', '.a{background:image-set(attr(title) 1x)}'], 'image-set-if' => ['css.url', '.a{background:image-set(if(else: var(--x)) 1x)}'],
    'image-set-own' => ['css.url', '.a{background:image-set(--f() 1x)}'], 'image-set-case' => ['css.url', '.a{background:IMAGE-SET(/**/v\61r(--x) 1x)}'], 'src-var' => ['css.url', '.a{background:src(var(--x))}'], 'cross-fade-var' => ['css.url', '.a{background:cross-fade(var(--x), red)}'], 'image-set-second' => ['css.url', '.a{background:image-set("/a.png" 1x, var(--x) 2x)}'], 'url-vt' => ['css.encoding', ".a{background:url(\x0B//evil.test)}"],
    'comment-open' => ['css.syntax', '.a{} /* x'], 'brace-open' => ['css.syntax', '.a{color:red'], 'brace-extra' => ['css.syntax', '.a{}}'], 'brace-mixed' => ['css.syntax', '.a{(}'], 'quote-open' => ['css.syntax', '.a{content:"x}'], 'quote-line' => ['css.syntax', ".a{content:\"x\n\"}"],
    'style-close' => ['css.html', '.a{}</style><script>1</script>'], 'style-close-string' => ['css.html', '.a{content:"</style>"}'], 'html-comment' => ['css.html', '<!-- .a{} -->'], 'null' => ['css.encoding', ".a\0{}"], 'expression' => ['css.code', '.a{width:expression(alert(1))}'], 'binding' => ['css.code', '.a{-moz-binding:url(/x.xml)}'], 'url-space' => ['css.syntax', '.a{background:url(/a b)}'],
] as $id => [$code, $css]) {
    test("css.bad.$id", fn () => same($code, CssCheck::error($css)[0] ?? null, $css));
}
test('css.line', fn () => same(3, CssCheck::error(".a{}\n/* 1 */\n@import \"x\";")[2]));

// --- текст, который видит посетитель
use skeeks\siteblocks\html\VisibleText;
test('visible.text', function () {
    foreach (["<p>Два&nbsp;&amp; <b>три</b>,\n</p><p>четыре</p>" => 'Два & три, четыре', '<b>сло</b>во' => 'слово', 'а<br>б<td>в' => 'а б в', '<a title="скрыто" data-x="скрыто">1</a>' => '1', '1<!-- скрыто -->2' => '12', '1<script>скрыто</script><style>скрыто</style>' => '1',
        '<template>скрыто<template>скрыто</template>скрыто</template>1' => '1', '<textarea>скрыто</textarea>1<noscript>скрыто</noscript>' => '1', '&lt;b&gt;' => '<b>',
        '<span>Плитка</span><span>Мозаика</span>' => 'Плитка Мозаика', '<span>Плитка</span><i></i><b>Клей</b>' => 'Плитка Клей', '<b>сло</b><i>во</i>' => 'слово', '<span>Мак</span>Дональдс' => 'МакДональдс', '<span>А</span><span>Б</span><span>В</span>' => 'АБВ', '<b>5</b><i>Звёзд</i>' => '5 Звёзд', "1\u{200B} \u{2003}2" => '1 2'] as $html => $text) {
        same($text, VisibleText::of($html), $html);
    }
});
test('visible.answer', function () {
    $find = fn (string $html, string $question, string ...$answers) => VisibleText::answer(VisibleText::of($html), $question, $answers);
    same('слово, два', $find('<h3>В?</h3><b>слово</b> , <i>два</i>', 'В?', 'слово, два'), 'пробелы у знаков свои');
    same('сло во', $find('<h3>В?</h3>слово', 'В?', 'сло во'));
    same(null, $find('<h3>В?</h3>дата', 'В?', 'да'), 'кусок слова');
    same(null, $find('<h3>В?</h3>неда', 'В?', 'да'));
    same('да', $find('<h3>В?</h3>(да)', 'В?', 'да'));
    same('да', $find('<h3>В?</h3><p>раз</p><p>да</p><p>два</p>', 'В?', 'да'));
    same('Да, можно', $find('<h3>В?</h3>Да, можно', 'В?', 'Да', 'Да, можно'), 'самый длинный');
    same(null, $find('<h3>Да или нет?</h3><h4>Да или нет?</h4>', 'Да или нет?', 'Да'), 'внутри вопроса, и второй раз тоже');
    same('Да', $find('<p>Да</p><h3>Да или нет?</h3>', 'Да или нет?', 'Да'), 'ответ раньше вопроса');
    same('В? Да', $find('<h3>В?</h3><p>В? Да</p>', 'В?', 'В? Да'));
    same(null, $find('<p>В? Да</p>', 'В?', 'В? Да'));
    same(null, $find('<h3>Срок</h3>', 'Срок', 'Срок'), 'ответ совпал с вопросом');
    same(null, $find('<h3>В?</h3>раз<sx-abc-0></sx-abc-0>два', 'В?', 'раздва', 'раз два'), 'через место блока');
    same(null, $find('<h3>В?</h3>1', 'В?', '', ' '));
    $time = microtime(true);
    $find('<h3>да</h3>'.str_repeat('<b>да</b> ', 50000), 'да', 'да да', 'нет');
    ok(microtime(true) - $time < 1, 'время: '.(microtime(true) - $time));
});
test('css.data', function () {
    // картинка прямо в стиле: любой размер, в кавычках и без них
    foreach (['', '"', "'"] as $quote) {
        foreach ([1, 8, 48, 400] as $size) {
            same([], CssCheck::errors('.a{background:url('.$quote.'data:image/png;base64,'.str_repeat('A', $size * 1024).$quote.')}'), "$quote$size КБ");
        }
    }
    same([], CssCheck::errors('.a{background:image-set(linear-gradient(var(--a), rgb(0 0 0 / var(--b))) 1x, url(/b.png) type("image/png") calc(1x * 2))}'), 'переменная внутри градиента адресом не станет');
    same([], CssCheck::errors('.'.str_repeat('a', 60000).'{color:var(--site-color-primary)}'));
    same('css.syntax', CssCheck::error('.a{background:url(/a"b)}')[0]);
});
test('css.hostile', function () {
    ok(count(CssCheck::errors(str_repeat('@import "/a";', 1000))) <= 50, 'ошибок не больше, чем прочтут');
    foreach (['a', 'url(', '\\61 ', '"', '/*', '@import ', 'var(', 'url(/a)', '(', 'é'] as $piece) {
        $time = microtime(true);
        CssCheck::errors(str_repeat($piece, intdiv(300000, strlen($piece))));
        ok(microtime(true) - $time < 1, sprintf('%s: %.1f с', $piece, microtime(true) - $time));
    }
});
test('reserved.cut', function () {
    // признак между именем и «=»: после вырезания значение не должно достаться соседу
    foreach (['<iframe src data-sx-item="x"=javascript:a()>', "<iframe src data-sx-item='x' = javascript:a()>", "<iframe src=y data-sx-item=\"x\"\n=javascript:a()>", '<iframe src/data-sx-list=""=javascript:a()>', '<img src=a data-sx-item="x"/>', '<img src=a data-sx-item="x"/b=c>'] as $html) {
        $names = fn (string $html) => array_map(fn ($attribute) => [$attribute['name'], $attribute['value']], iterator_to_array(HtmlLexer::tokens($html), false)[0]['attributes']);
        $rest = array_values(array_filter($names($html), fn ($attribute) => !isset(AuthorHtml::RESERVED[$attribute[0]])));
        same($rest, $names($shown = AuthorHtml::withoutReserved($html)), $shown);
    }
});
test('reserved.many', function () {
    // признаков больше, чем атрибутов держит разбор: на страницу не попадает ни один
    ok(!str_contains(AuthorHtml::withoutReserved('<p '.str_repeat('a=1 ', 5000).str_repeat('data-sx-item=x ', 5000).'b>x</p>'), 'data-sx'), 'остался признак');
    $time = microtime(true);
    $parts = AuthorHtml::split(str_repeat('<sx-block><a data-sx-item>', 25000));
    same(50000, count($parts));
    ok(microtime(true) - $time < 1, sprintf('%.1f с', microtime(true) - $time));
    $time = microtime(true);
    Markup::mark(str_repeat('<tr><td>x</td></tr>', 50000), ['data-sx-item' => 'x']);
    ok(microtime(true) - $time < 1, sprintf('строки таблицы: %.1f с', microtime(true) - $time));
});
test('clean.hostile', function () {
    // сверх предела поле выводится простым текстом: ни слова не пропало, сервер не занят
    foreach (['глубина' => str_repeat('<b>', 5000).'СЛОВО', 'глубина с закрытием' => 'до'.str_repeat('<div>', 300).'СЛОВО'.str_repeat('</div>', 300).'после', 'атрибуты' => '<p '.implode(' ', array_map(fn ($i) => "data-a$i=1", range(1, 30000))).'>СЛОВО</p>'] as $name => $html) {
        $time = microtime(true);
        $clean = HtmlCleaner::clean($html, $simple);
        ok(microtime(true) - $time < 0.5, sprintf('%s: %.1f с', $name, microtime(true) - $time));
        ok(str_contains($clean, 'СЛОВО') && $simple === true && !str_contains($clean, '<'), "$name: ".mb_substr($clean, 0, 200));
    }
    same('<p>'.str_repeat('<b>', 100).'x'.str_repeat('</b>', 100).'</p>', HtmlCleaner::clean('<p>'.str_repeat('<b>', 100).'x'.str_repeat('</b>', 100).'</p>', $simple));
    same(false, $simple);
});
test('pcre.wrapper', function () {
    // сбой регулярного выражения — ошибка, а не «не найдено»: мимо обёртки их в пакете не вызывают
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(getenv('SX_SRC') ?: __DIR__.'/../../src', FilesystemIterator::SKIP_DOTS)) as $file) {
        $file->getFilename() === 'Pcre.php' or same(0, preg_match('~(?<![\w>:])preg_(?!quote)\w+\s*\(~', file_get_contents($file->getPathname())), $file->getFilename());
    }
});
test('pcre.refusal', function () {
    // у PCRE кончился предел: стиль, скрипт и текст не проходят проверку
    $first = ini_get('auto_prepend_file'); // php -r его не подключает; там бывает замена расширения
    $code = ($first ? 'require '.var_export($first, true).'; ' : '').'require '.var_export(realpath(__DIR__.'/lib.php'), true).'; use skeeks\siteblocks\{css\CssCheck, js\JsCheck, security\Executable};
        echo json_encode([CssCheck::error(".a{color:red}")[0] ?? null, JsCheck::error("a </bbbbbbbbbb")[0] ?? null, Executable::added("", "<p open=\"x\">y</p>") !== []]);';
    $process = proc_open([PHP_BINARY, '-d', 'pcre.jit=0', '-d', 'pcre.backtrack_limit=0', '-r', $code], [1 => ['pipe', 'w']], $pipes, null, ['SX_SRC' => (string) getenv('SX_SRC'), 'PATH' => getenv('PATH')]);
    same('["css.syntax","js.encoding",true]', stream_get_contents($pipes[1]));
    proc_close($process);
});
test('split.seal', fn () => same(['a&lt;', 'a <b>', '&lt;'], array_map(AuthorHtml::seal(...), ['a<', 'a <b>', '<'])));

test('open.form', function () {
    foreach (['' => false, 'form' => false, '<form>' => true, '<FORM a="</form>">' => true, '<form></form>' => false, '<form></FORM ><form>' => true, '<!--<form>-->' => false, '<script>"<form>"</script>' => false, '<textarea><form></textarea>' => false, '<form><textarea></form></textarea>' => true, '<formx>' => false, '<i title="<form>">' => false] as $html => $open) {
        same($open, OpenForm::after((string) $html), (string) $html);
    }
    same([true, true, false], [OpenForm::after('<p>', true), OpenForm::after('<formx></formx>', true), OpenForm::after('</form>', true)]);
    $blocks = TemplateBlocks::extract('<sx-block a="1"></sx-block>{{ "<form>" }}<sx-block a="2"></sx-block><form {% if x %}class="a>b"{% endif %}><sx-block a="3"></sx-block></form><sx-block a="4"></sx-block>', 'abc');
    same([false, false, true, false], $blocks->inForm);
});
