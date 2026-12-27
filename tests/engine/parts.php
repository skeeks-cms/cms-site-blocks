<?php
// Готовые части страницы: {% part %}. Образцы разметки, по которым видно незакрытый тег. Закрытый текст записи.
use skeeks\siteblocks\html\SectionHtml;
use skeeks\siteblocks\page\{ClosedText, PageHost, PagePart};
use skeeks\siteblocks\template\{ArrayFragments, Budget, CheckResult, Limits, RenderResult, Template, Type};
use skeeks\siteblocks\template\liquid\element\PartTag;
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
