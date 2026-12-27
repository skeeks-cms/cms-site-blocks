<?php
use skeeks\siteblocks\template\Type;

test('field.branches', function () {
    // ветви, которые на этих данных не выполняются
    foreach (['{% if item.sale %}{{ item.nmae }}{% endif %}', '{% unless item.id %}{{ item.nmae }}{% endunless %}', '{% case item.id %}{% when 1 %}{{ item.nmae }}{% endcase %}',
        '{% for x in item.images %}{{ x.nmae }}{% endfor %}', '{% for x in items %}{% else %}{{ item.nmae }}{% endfor %}', '{% if item.nmae %}{% endif %}', '{% if item.id and item.sale and item.nmae == 1 %}{% endif %}',
        '{% if item.sale %}{% elsif item.nmae %}{% endif %}', '{% case item.nmae %}{% when 1 %}{% endcase %}', '{% assign x = item.nmae %}', '{{ item.name | default: item.nmae }}', '{% for x in item.nmae %}{% endfor %}',
        '{% for x in items limit: item.nmae %}{% endfor %}', '{% for i in (1..item.nmae) %}{% endfor %}', '{% cart_button item class: item.nmae %}', '<table>{% tablerow x in items cols: item.nmae %}{% endtablerow %}</table>',
        '<table>{% tablerow x in items %}{{ x.nmae }}{% endtablerow %}</table>', '{{ nmae }}'] as $source) {
        issues(['field.unknown'], $source);
    }
});
test('field.loop', function () {
    issues([], '{% for x in items %}{{ x.name }}{{ forloop.index }}{% for t in x.tags %}{{ t }}{{ forloop.parentloop.index }}{% endfor %}{% endfor %}');
    issues(['field.unknown'], '{% for x in items %}{% endfor %}{{ x.name }}');
    issues(['field.unknown'], '{{ forloop.index }}');
    issues(['field.unknown'], '{% for x in items %}{{ forloop.idx }}{% endfor %}');
    issues(['loop.type'], '{% for x in item %}{% endfor %}');
    issues(['loop.type'], '{% for x in item.name %}{% endfor %}');
});
test('field.links', function () {
    issues([], '{{ item.props.city.name }}{{ item.props.city.props.region.name }}');
    issues(['field.depth'], '{{ item.props.city.props.region.country.name }}');
    issues(['field.depth'], '{% for c in item.props.cities %}{% assign r = c.props.region %}{{ r.country.name }}{% endfor %}');
    same('', html('{{ item.props.city.props.region.country.name }}'), 'и в данных дальше двух связей пусто');
    same('Химки, Московская; Химки,Тверь,', html('{{ item.props.city.name }}, {{ item.props.city.props.region.name }}; {% for c in item.props.cities %}{{ c.name }},{% endfor %}'));
});
test('field.dynamic', fn () => issues(['field.dynamic'], '{{ item[item.name] }}'));
test('field.assign', function () {
    issues([], '{% assign x = items.first %}{{ x.name }}');
    issues(['field.unknown'], '{% assign x = items.first %}{{ x.nmae }}');
    issues(['variable.taken'], '{% assign item = "x" %}');
    issues(['variable.mixed'], '{% assign y = "a" %}{% if item.id %}{% assign y = items %}{% endif %}{{ y }}');
});
test('field.assign-branches', fn () => issues(['field.unknown', 'field.unknown'], '{% if item.sale %}a{% elsif item.id %}{{ item.nmae }}{% else %}{{ item.eman }}{% endif %}'));
test('type.output', fn () => issues(['output.type', 'output.type'], '{{ item }}{{ item.tags }}'));
test('type.condition', function () {
    issues([], '{% if item.count > 2 and item.name == "x" or item.tags contains "хит" %}{% endif %}{% if item.name == blank %}{% endif %}');
    issues(['condition.type'], '{% if item.price > 10 %}{% endif %}');
    issues(['condition.type'], '{% if item == "x" %}{% endif %}');
});
test('type.filter', function () {
    issues(['filter.arguments'], '{{ item.name | truncate }}');
    issues(['filter.type'], '{{ item.text | upcase }}');
    issues(['filter.type'], '{{ item.name | number }}');
    issues([], '{{ item.text | strip_html | truncate: 20 }}{{ item.count | plural: "товар", "товара", "товаров" }}{{ item.date | date: "%d.%m.%Y" }}');
});
test('fragment.params', function () {
    $button = [template('<a href="{{ url }}">{{ text }}{{ note }}</a>', ['text' => Type::string(), 'url' => Type::url(), 'note' => Type::string()->optional()], 'button')];
    issues([], '{% render "button", text: "Подробнее", url: item.url %}', $button);
    same('<a href="/p/7">Подробнее</a>', html('{% render "button", text: "Подробнее", url: item.url %}', [], $button));
    issues(['fragment.param'], '{% render "button", text: "x" %}', $button);
    issues(['fragment.param'], '{% render "button", text: "x", url: item.url, colour: "red" %}', $button);
    issues(['fragment.param'], '{% render "button", text: item, url: item.url %}', $button);
    issues(['fragment.form'], '{% render "button" with item, text: "x", url: item.url %}', $button);
});
test('fragment.fields', function () {
    issues(['field.unknown'], '{% if item.sale %}{% render "f" %}{% endif %}', [template('{{ item.name }}', [], 'f')]);
    $deep = [];
    for ($i = 0; $i < 8; $i++) {
        $deep[] = template($i < 7 ? '{% render "f'.($i + 1).'" %}' : 'x', [], "f$i");
    }
    issues(['fragment.depth'], '{% render "f0" %}', $deep);
});
test('issue.line', function () {
    $issue = check("a\nb\n{% if item.sale %}\n{{ item.nmae }}\n{% endif %}")->issues[0];
    same([4, 'test'], [$issue->line, $issue->template]);
    same(3, check("a\n\n<b style=\"{{ item.name }}\">")->issues[0]->line);
});
test('uses', function () {
    $f = [template('{% for c in list %}{{ c.props.region.name }}{% endfor %}{{ who.name }}', ['list' => Type::list(itemType()->fields()['props']->fields()['city']), 'who' => itemType()], 'f')];
    $uses = check('{% for x in items %}{{ x.name }}{% render "f", list: x.props.cities, who: x %}{% if x.sale %}{{ x.props.city.name }}{% endif %}{% endfor %}', $f)->uses;
    foreach (['items[].name', 'items[].props.cities[].props.region.name', 'items[].props.city.name', 'items[].sale'] as $path) {
        ok(in_array($path, $uses, true), "$path не найден в ".implode(', ', $uses));
    }
    ok(!in_array('items[].props.region.name', $uses, true) && !in_array('items[].text', $uses, true), 'лишнее поле');
});
test('empty.string', fn () => same('нет', html('{% if item.old_price %}<s>{{ item.old_price }}</s>{% else %}нет{% endif %}')));
test('functions', function () {
    foreach ([
        '{{ item.text | strip_html }}' => 'Текст', '{{ "раз два три" | truncate: 9 }}' => 'раз два…', '{{ 21 | plural: "товар","товара","товаров" }}' => 'товар',
        '{{ 12 | plural: "товар","товара","товаров" }}' => 'товаров', '{{ 3 | plural: "товар","товара","товаров" }}' => 'товара', '{{ 1234567.5 | number: 2 }}' => "1\u{A0}234\u{A0}567,50",
        '{{ item.date | date: "%-d %B %Y" }}' => '26 декабря 2026', '{{ item.tags | join: ", " }}' => 'новинка, хит', '{{ items.size }}{{ item.tags.first }}' => '2новинка',
        '{{ "a b/я" | url_encode }}' => 'a%20b%2F%D1%8F', '{{ 7 | modulo: 4 }}{{ 7 | plus: 1 }}{{ 7 | minus: 9 }}' => '38-2', '{{ "аба" | replace: "а", "о" }}' => 'обо',
        '{{ "Аб" | upcase }}{{ "Аб" | downcase }}{{ "б" | prepend: "а" }}' => 'АБабаб', '{{ 0.1 | plus: 0.2 }}' => '0.3',
    ] as $source => $expected) {
        issues([], $source);
        same($expected, html($source), $source);
    }
});

// --- проверка до публикации называет все ошибки
test('collect.all', function () {
    foreach (['html.tag', 'html.handler', 'field.unknown', 'output.style', 'html.url'] as $code) {
        ok(in_array($code, collected("<script>if (a<b) {}</script>\n<p onclick=\"x\">{{ item.nope }}</p>\n<p style=\"{{ item.name }}\">x</p><a href=\"javascript:1\">y</a>"), true), $code);
    }
    same(['tag.forbidden', 'tag.forbidden', 'html.handler'], collected("{% capture a %}{{ item.name }}{% endcapture %}\n{% echo item.name %}\n<p onload=\"\">"));
    same([], collected('<ul>{% for x in items %}<li class="{% if x.sale %}a{% else %}b{% endif %}"><a href="{{ x.url }}">{{ x.name }}</a></li>{% endfor %}</ul>'));
});
test('collect.render', function () {
    // собранное с ошибками показывать нельзя, даже по недосмотру
    $engine = new skeeks\siteblocks\template\liquid\LiquidEngine(new skeeks\siteblocks\template\ArrayFragments, collect: true);
    try {
        $engine->render(template('<p>{{ item.name }}</p>'), ['item' => item(), 'items' => []], new TestHost);
    } catch (LogicException) {
        return;
    }
    throw new Exception('движок проверки показал шаблон');
});
