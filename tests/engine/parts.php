<?php
// Готовые части страницы: {% part %}. Образцы разметки, по которым видно незакрытый тег. Закрытый текст записи.
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\page\{ClosedText, PageHost, PagePart};
use skeeks\siteblocks\template\{ArrayFragments, Budget, CheckResult, Limits, RenderResult, Template, Type};
use skeeks\siteblocks\template\liquid\element\{AreaPartTag, BlockPartTag, PartTag};
use skeeks\siteblocks\template\liquid\LiquidEngine;

function pageEngine(array $fragments = [], bool $collect = false): LiquidEngine
{
    return new LiquidEngine(new ArrayFragments(...$fragments), new Limits, [PartTag::class], $collect);
}
function pageCheck(string $source, array $fragments = []): CheckResult
{
    return pageEngine($fragments, true)->check(template($source));
}
function pageShow(string $source, array $over = [], array $fragments = []): RenderResult
{
    return pageEngine($fragments)->render(template($source), ['item' => item($over), 'items' => [item(), item()]], new PageHost(new TestHost, 'abc'));
}
/** Шаблон отвергают и проверка, и показ. */
function pageRefused(string $code, string $source, array $fragments = []): void
{
    ok(in_array($code, array_map(fn ($issue) => $issue->code, pageCheck($source, $fragments)->issues), true), "проверка пропустила $code: $source — ".implode('; ', pageCheck($source, $fragments)->issues));
    same($code, pageShow($source, [], $fragments)->error?->code, "показ $source");
}

test('part.html', function () {
    $host = new PageHost(new TestHost, 'abc');
    $html = pageEngine()->render(template('<main>{% part "text" %}</main>{%- part "breadcrumbs", class: "crumbs crumbs--top" -%}{% part "schema", type: "news" %}{% part \'text\' %}x'), ['item' => item()], $host);
    same('part.twice', $html->error?->code);
    $host = new PageHost(new TestHost, 'abc');
    $result = pageEngine()->render(template('<main>{% part "text" %}</main>{% part "breadcrumbs", class: "crumbs crumbs--top" %}{% part "schema" %}'), ['item' => item()], $host);
    ok($result->ok(), (string) $result->error);
    $pieces = $host->split($result->html);
    same(['<main>', 'text', '</main>', 'breadcrumbs', '', 'schema', ''], array_map(fn ($piece) => $piece instanceof PagePart ? $piece->name : $piece, $pieces));
    same([[], ['class' => 'crumbs crumbs--top'], ['type' => 'article']], [$pieces[1]->args, $pieces[3]->args, $pieces[5]->args]);
    try { // второй рубеж: сюда часть дважды не доходит
        $host->element('part', [], ['name' => 'text']);
        ok(false, 'вторая часть text');
    } catch (skeeks\siteblocks\template\TemplateError $error) {
        same('part.twice', $error->issueCode);
    }
    same(['text', 'breadcrumbs', 'schema'], pageCheck('<main>{% part "text" %}</main>{% part "breadcrumbs" %}{% part "schema" %}')->parts);
});
test('part.closed.list', function () {
    pageRefused('part.unknown', '{% part "login" %}');
    pageRefused('part.unknown', '{% part "TEXT" %}');
    pageRefused('part.unknown', '{% part item.name %}');
    pageRefused('part.unknown', '{% part text %}');
    pageRefused('part.unknown', '{% part %}');
    pageRefused('part.unknown', '{% part 5 %}');
    pageRefused('part.argument', '{% part "text", class: "x" %}');
    pageRefused('part.argument', '{% part "breadcrumbs", label: "x" %}');
    pageRefused('part.argument', '{% part "breadcrumbs", class: "a", class: "b" %}');
    pageRefused('part.argument', '{% part "breadcrumbs", class: item.name %}');
    pageRefused('part.argument', '{% part "breadcrumbs", class: \'a" onclick=\' %}');
    pageRefused('part.argument', "{% part 'breadcrumbs', class: '\"><script>' %}");
    pageRefused('part.argument', "{% part 'breadcrumbs', class: 'a\n' %}");
    pageRefused('part.argument', "{% part 'breadcrumbs', class: 'a>' %}");
    pageRefused('part.argument', '{% part "schema", type: "Product" %}');
    pageRefused('part.argument', '{% part "schema", type: item.name %}');
    pageRefused('syntax', '{% part "breadcrumbs" class "x" %}');
});
test('part.place', function () {
    foreach (['<a title="{% part "text" %}">x</a>', '<div {% part "text" %}>x</div>', '<{% part "text" %}>', '<a href={% part "text" %}>x</a>'] as $source) {
        pageRefused('html.place', $source);
    }
});
test('part.once', function () {
    pageRefused('part.twice', '{% part "text" %}<hr>{% part "text" %}');
    pageRefused('part.twice', '{% for i in items %}{% part "text" %}{% endfor %}');
    pageRefused('part.twice', '{% tablerow i in items %}{% part "text" %}{% endtablerow %}');
    pageRefused('part.twice', '{% for i in items %}{% if i.sale %}{% part "schema" %}{% endif %}{% endfor %}');
    pageRefused('part.twice', '{% if item.sale %}{% part "text" %}{% endif %}{% if item.name %}{% part "text" %}{% endif %}');
    pageRefused('part.twice', '{% if item.sale %}{% part "text" %}{% endif %}{% part "text" %}');
    same([], pageCheck('{% if item.sale %}<b>1</b>{% part "text" %}{% elsif item.name %}{% part "text" %}{% else %}{% part "text" %}{% endif %}{% part "schema" %}')->issues, 'в разных ветвях');
    same([], pageCheck('{% case item.name %}{% when "a" %}{% part "text" %}{% else %}{% part "text" %}{% endcase %}')->issues, 'case');
    same([], pageCheck('{% unless item.sale %}{% part "text" %}{% else %}{% part "text" %}{% endunless %}')->issues, 'unless');
});
test('part.page.only', function () {
    refused('tag.forbidden', '{% part "text" %}'); // карточка: такого тега в её движке нет
    pageRefused('part.place', '{% render "f" %}', [new Template('f', '<b>{% part "text" %}</b>', [])]);
});
test('part.mark.foreign', function () {
    // Метку в данных никто не угадает, а угаданная без показанной части ничего не вставляет.
    $mark = '<sx-abc-part-text></sx-abc-part-text>';
    $host = new PageHost(new TestHost, 'abc');
    $result = pageEngine()->render(template('<i>{{ item.name }}</i>{{ item.text | raw }}'), ['item' => item(['name' => $mark, 'text' => $mark])], $host);
    same([$result->html], $host->split($result->html), 'без части на странице метка — обычный текст');
    ok(str_contains($result->html, '&lt;sx-abc-part'), 'в названии метка экранирована');
});
test('page.samples', function () {
    $errors = function (string $source, array $fragments = []): array {
        $check = pageCheck($source, $fragments);
        same([], $check->issues, $source.implode('; ', $check->issues));

        return array_values(array_unique(array_filter(array_map(fn ($sample) => ($error = (new SectionHtml($sample))->error) ? $error[0].':'.$error[2] : '', $check->samples))));
    };
    foreach (['<h1>{{ item.name }}</h1>{% part "text" %}', '<ul>{% for i in items %}<li>{{ i.name }}</li>{% endfor %}</ul>', '<table>{% for i in items %}<tr><td>{{ i.name }}</td></tr>{% endfor %}</table>',
        '{% if item.sale %}<a href="/x">{% endif %}y{% if item.sale %}</a>{% endif %}', '{% if item.sale %}<b class="a">{% else %}<b>{% endif %}x</b>', '<img src="{{ item.url }}" alt="{{ item.name }}">',
        '<table>{% tablerow i in items cols: 2 %}{{ i.name }}{% endtablerow %}</table>', "<p>\n{% comment %} <div> {% endcomment %}</p>", '{% raw %}<b>{{</b>{% endraw %}', '{% for i in items %}{% if i.sale %}{% break %}{% endif %}<b>x</b>{% endfor %}<i>y</i>', '<p>{% for i in items %}{% break %}{% endfor %}</p>'] as $good) {
        same([], $errors($good), $good);
    }
    foreach (['<div><h1>x</h1>' => 'html.open:1', 'x</div>' => 'html.close:1', "<div>\n<p>x\n</div>" => 'html.close:3', '{% if item.sale %}<div>{% endif %}x' => 'html.open:1', '{% if item.sale %}<div>{% endif %}x</div>' => 'html.close:1', '{% for i in items %}{% break %}{% endfor %}<div>' => 'html.open:1', '{% if item.sale %}<b>x</b>{% else %}<i>x{% endif %}' => 'html.open:1',
        "<b>1</b>\n{% if item.sale %}\n<i>2</i>\n{% else %}\n<i>3</i>\n{% endif %}\n<u>4" => 'html.open:7', '{% for i in items %}<li>x</li>{% else %}<li>{% endfor %}' => 'html.open:1', '<ul>{% for i in items %}<li>{{ i.name }}{% endfor %}</ul>' => 'html.close:1',
        '{% case item.name %}{% when "a" %}{% when "b" %}{% when "c" %}<div>{% endcase %}' => 'html.open:1', '<table><tr><td>1</table>' => 'html.close:1'] as $bad => $error) {
        ok(in_array($error, $errors($bad), true), "$bad: ждали $error, вышло ".implode(', ', $errors($bad)));
    }
    same(['html.open:1'], $errors('<p>x</p>{% render "f" %}', [new Template('f', '<div>{% if true %}y{% endif %}', [])]), 'фрагмент');
    same([], pageCheck('<div>')->issues, 'незакрытый тег — забота образцов');
    same([], engine()->check(template('<div>'))->samples, 'карточке образцы не нужны');
});
test('page.raw.fields', function () {
    same(['item.text'], pageCheck('{{ item.text | raw }}')->raw);
    same([], pageCheck('{{ item.text }}')->raw);
    same([], pageCheck('{{ item.text | strip_html }}')->raw);
});
test('text.closed', function () {
    foreach (['<p>раз<p>два' => '<p>раз</p><p>два</p>', '<div class="a" id=\'b\'><b>x</div>' => '<div class="a" id="b"><b>x</b></div>', '<ul><li>a<li>b</ul>' => '<ul><li>a</li><li>b</li></ul>', 'a < b<i>c' => 'a &lt; b<i>c</i>',
        '<p lang="ru" class="MsoNormal">x<o:p></o:p>' => '<p lang="ru" class="MsoNormal">x</p>', '<a href="/x?a=1&amp;b=2">x' => '<a href="/x?a=1&amp;b=2">x</a>', '<!-- заметка --><b>x' => '<b>x</b>', '<b>x</b' => '<b>x</b>', '<p data-sx-item="x">y' => '<p>y</p>', '<div tabindex="-1" contenteditable="false">y' => '<div>y</div>'] as $source => $closed) {
        same($closed, ClosedText::of($source), $source);
        same(null, (new SectionHtml(ClosedText::of($source), false))->error, $source);
    }
    foreach (['<p><button>x</button>', '<div><script>f()</script>', '<b onclick="f()">x', '<div><sx-block type="menu"></sx-block>', '<div><form action="/x"><p>x</p></form>', '<div><svg><path d="M0"/></svg>', '<div><a href="javascript:f()">x</a>', '<div><input name="a">',
        '<div><style>a{}</style>x', '<div><noscript>x</noscript>', '<p><template><b>x</b></template>', '<div><iframe></iframe>', '<div class="x" style="behavior:url(x)">', '<div><textarea>x</textarea>', '<div><video src="x"><object data="y"></object>', '<div', '<p title="x>y',
        str_repeat('<div>', 300).'x', '<b '.implode(' ', array_map(fn ($i) => "a$i", range(1, 600))).'>x', str_repeat('<p>x', 300000)] as $source) {
        same(null, ClosedText::of($source), 'потеря не замечена: '.substr($source, 0, 80).' → '.substr((string) ClosedText::of($source), 0, 80));
    }
});

// ---------- шапка и подвал ----------
function areaEngine(array $fragments = [], bool $collect = false): LiquidEngine
{
    return new LiquidEngine(new ArrayFragments(...$fragments), new Limits, [AreaPartTag::class], $collect);
}
function areaRefused(string $code, string $source, array $fragments = []): void
{
    $issues = areaEngine($fragments, true)->check(template($source))->issues;
    ok(in_array($code, array_map(fn ($issue) => $issue->code, $issues), true), "проверка пропустила $code: $source — ".implode('; ', $issues));
    same($code, areaEngine($fragments)->render(template($source), ['item' => item(), 'items' => [item(), item()]], new PageHost(new TestHost, 'abc'))->error?->code, "показ $source");
}
test('area.part.list', function () {
    $source = '<header>{% part "search", class: "s s--top", label: "Поиск: «товары»" %}{% part "login" %}{% part "mobile-menu", root: "uslugi/uborka-1", label: "Меню" %}</header>';
    $host = new PageHost(new TestHost, 'abc');
    $result = areaEngine()->render(template($source), ['item' => item()], $host);
    ok($result->ok(), (string) $result->error);
    same([['search', ['class' => 's s--top', 'label' => 'Поиск: «товары»']], ['login', []], ['mobile-menu', ['root' => 'uslugi/uborka-1', 'label' => 'Меню']]],
        array_values(array_map(fn ($piece) => [$piece->name, $piece->args], array_filter($host->split($result->html), fn ($piece) => $piece instanceof PagePart))));
    $check = areaEngine([], true)->check(template($source));
    same([[], ['search', 'login', 'mobile-menu'], [['root' => 'uslugi/uborka-1', 'label' => 'Меню']]], [$check->issues, $check->parts, $check->partArgs['mobile-menu']]);
    foreach (['text', 'breadcrumbs', 'schema', 'cart', 'favorites', 'compare', 'Search', 'mobile_menu'] as $name) {
        areaRefused('part.unknown', "{% part \"$name\" %}");
    }
    foreach (['cart' => 'вместе с шаблонами магазина', 'breadcrumbs' => 'только в шаблоне страницы записи', 'net' => 'есть: search, login, mobile-menu'] as $name => $says) {
        $message = (string) areaEngine([], true)->check(template("{% part \"$name\" %}"))->issues[0];
        ok(str_contains($message, $says), $message);
    }
    foreach (['search', 'login', 'mobile-menu'] as $name) {
        pageRefused('part.unknown', "{% part \"$name\" %}");
        refused('tag.forbidden', "{% part \"$name\" %}");
    }
});
test('area.part.args', function () {
    foreach (['"<b>x</b>"', '"a>b"', '""', '"  "', 'item.name', '5', '"'.str_repeat('я', 61).'"', "\"раз\nдва\"", "\"\u{85}\""] as $label) {
        areaRefused('part.argument', "{% part \"login\", label: $label %}");
    }
    foreach (['"current"', '"../x"', '"a//b"', '"/a"', '"a b"', '"a/"', "\"a'\"", 'item.name', '"'.str_repeat('a', 256).'"'] as $root) {
        areaRefused('part.argument', "{% part \"mobile-menu\", root: $root %}");
    }
    areaRefused('part.argument', '{% part "search", root: "uslugi" %}');
    areaRefused('part.argument', '{% part "login", class: \'a" onclick=\' %}');
    areaRefused('part.argument', '{% part "login", label: "a", label: "b" %}');
    foreach (['"'.str_repeat('я', 60).'"', '"Rock &amp; \'n\' roll"', '"[sx]w=form[/sx]"'] as $label) {
        same([], areaEngine([], true)->check(template("{% part \"login\", label: $label %}"))->issues, $label);
    }
    foreach (['"услуги"', '"uslugi/seo-2.0"', '"15"'] as $root) {
        same([], areaEngine([], true)->check(template("{% part \"mobile-menu\", root: $root %}"))->issues, $root);
    }
});
test('area.part.place', function () {
    areaRefused('html.place', '<a title="{% part "search" %}">x</a>');
    areaRefused('html.place', '<div {% part "login" %}>x</div>');
    areaRefused('part.twice', '{% part "login" %}<hr>{% part "login" %}');
    areaRefused('part.twice', '{% for i in items %}{% part "search" %}{% endfor %}');
    areaRefused('part.place', '{% render "f" %}', [new Template('f', '<b>{% part "login" %}</b>', [])]);
    same([], areaEngine([], true)->check(template('{% if item.sale %}{% part "login" %}{% else %}<b>x</b>{% part "login" %}{% endif %}'))->issues, 'в разных ветвях');
});
test('area.samples', function () {
    $error = fn (string $source) => (new SectionHtml(areaEngine([], true)->check(template($source))->samples[0]))->error[0] ?? null;
    foreach (['<header>{% part "search" %}{% part "login" %}{% part "mobile-menu" %}</header>', '<ul><li>{% part "login" %}</li></ul>'] as $good) {
        same(null, $error($good), $good);
    }
    // Что встанет на место части, известно заранее: форма в форме и ссылка в ссылке видны до публикации.
    foreach (['<form>{% part "search" %}</form>', '<a href="/">{% part "login" %}</a>', '<header>{% part "search" %}'] as $bad) {
        ok($error($bad) !== null, $bad);
    }
});

test('part.wrapper', function () {
    // Обёртка блока: свой закрытый перечень, образцы разметки, метки на местах частей.
    $engine = fn (bool $collect) => new LiquidEngine(new ArrayFragments, new Limits, [BlockPartTag::class], $collect);
    $wrapper = fn (string $source) => new Template('t', $source, ['items' => Type::markup(), 'count' => Type::int()]);
    $check = fn (string $source) => $engine(true)->check($wrapper($source));
    $result = $check('<div>{% part "map", point: "coords", class: "a b" %}{%- if count > 1 -%}{% part "choices", field: "city", label: "Все & города" %}{% endif %}{{ items }}</div>');
    same([[], ['map' => [['point' => 'coords', 'class' => 'a b']], 'choices' => [['field' => 'city', 'label' => 'Все & города']]]], [$result->issues, $result->partArgs]);
    foreach ($result->samples as $sample) {
        same(null, (new SectionHtml($sample, false))->error, $sample);
    }
    ok(str_contains($result->samples[0], '<div></div><div><button>x</button></div>'), $result->samples[0]);
    foreach (['{% part "text" %}' => 'part.unknown', '{% part "login" %}' => 'part.unknown', '{% part "Map" %}' => 'part.unknown', '{% part "map", label: "x" %}' => 'part.argument', '{% part "map", point: "1a" %}' => 'part.argument', '{% part "map", point: "a.b" %}' => 'part.argument', '{% part "map", point: "" %}' => 'part.argument',
        '{% part "map", class: count %}' => 'part.argument', '{% part "choices" %}' => 'part.argument', '{% part "choices", field: "a", label: "" %}' => 'part.argument', '{% part "map" %}{% part "map" %}' => 'part.twice', '{% for i in (1..2) %}{% part "map" %}{% endfor %}' => 'part.twice', '<b {% part "map" %}>' => 'html.place'] as $source => $code) {
        ok(in_array($code, array_map(fn ($issue) => $issue->code, $check($source)->issues), true), "$source: ".implode('; ', $check($source)->issues));
        same($code, $engine(false)->render($wrapper($source), ['items' => 'x', 'count' => 1], new PageHost(new TestHost, 'abc'))->error?->code, "показ $source");
    }
    refused('tag.forbidden', '{% part "map" %}');
    pageRefused('part.unknown', '{% part "map" %}');
});
