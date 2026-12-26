<?php
use skeeks\siteblocks\template\{Template, Type};
use skeeks\siteblocks\template\liquid\{SiteExtension, SiteFilters};
use skeeks\siteblocks\template\liquid\element\CartButtonTag;
use Keepsuit\Liquid\Environment;

const EVIL = '<img src=x onerror=alert(1)>"\'';
const SAFE = '&lt;img src=x onerror=alert(1)&gt;&quot;&#039;';

// --- закрытые списки
test('lists.elements', function () {
    // без пакетов рабочих элементов нет
    same('tag.forbidden', (new skeeks\siteblocks\template\liquid\LiquidEngine(new skeeks\siteblocks\template\ArrayFragments))->render(template('{% cart_button item %}'), ['item' => item(), 'items' => []], new TestHost)->error?->code);
});
test('lists.tags', function () {
    $env = new Environment(extensions: [new SiteExtension(20, [CartButtonTag::class])]);
    $tags = array_keys($env->tagRegistry->all());
    sort($tags);
    same(['assign', 'break', 'cart_button', 'case', 'continue', 'for', 'if', 'raw', 'render', 'tablerow', 'unless'], $tags);
});
test('lists.filters', function () {
    $env = new Environment(extensions: [new SiteExtension(20, [CartButtonTag::class])]);
    $all = $env->filterRegistry->all();
    $signatures = array_keys(SiteFilters::SIGNATURES);
    sort($all); sort($signatures);
    same($signatures, $all, 'описанные и настоящие функции');
});
foreach (['cycle' => "{% cycle 'a','b' %}", 'echo' => '{% echo item.name %}', 'liquid' => "{% liquid\n echo item.name %}", 'ifchanged' => '{% ifchanged %}{{ item.name }}{% endifchanged %}',
    'capture' => '{% capture x %}{{ item.name }}{% endcapture %}', 'increment' => '{% increment x %}', 'decrement' => '{% decrement x %}', 'include' => "{% include 'x' %}", 'doc' => '{% doc %}x{% enddoc %}'] as $tag => $source) {
    test("tag.$tag", fn () => refused('tag.forbidden', $source));
}
test('filter.standard', function () {
    // стандартные функции движка, которых в списке нет
    foreach (['split' => "'a'", 'concat' => 'items', 'map' => "'name'", 'escape' => '', 'newline_to_br' => '', 'json' => '', 'replace_first' => "'a','b'", 'times' => '9', 'where' => "'a'", 'set_context' => ''] as $name => $args) {
        $source = "{{ item.name | $name".($args === '' ? '' : ": $args").' }}';
        same('filter.unknown', render($source)->error?->code, $source);
        issues(['filter.unknown'], $source);
    }
});

// --- экранирование: одно и то же значение во всех местах, где бывает вывод
foreach ([
    'plain' => '{{ item.name }}',
    'if' => '{% if item.id %}{{ item.name }}{% endif %}',
    'elsif' => '{% if item.sale %}{% elsif item.id %}{{ item.name }}{% endif %}',
    'else' => '{% if item.sale %}{% else %}{{ item.name }}{% endif %}',
    'unless' => '{% unless item.sale %}{{ item.name }}{% endunless %}',
    'unless.else' => '{% unless item.id %}{% else %}{{ item.name }}{% endunless %}',
    'case' => '{% case item.id %}{% when 7 %}{{ item.name }}{% endcase %}',
    'case.else' => '{% case item.id %}{% when 1 %}{% else %}{{ item.name }}{% endcase %}',
    'for' => '{% for x in items limit: 1 %}{{ x.name }}{% endfor %}',
    'for.else' => '{% for x in item.images %}{% else %}{{ item.name }}{% endfor %}',
    'nested' => '{% for x in items limit: 1 %}{% unless x.sale %}{% case x.id %}{% when 7 %}{{ x.name }}{% endcase %}{% endunless %}{% endfor %}',
    'assign' => '{% assign x = item.name %}{{ x }}',
    'filter' => "{{ item.name | append: '' }}",
    'default' => '{{ item.old_price | default: item.name }}',
    'fragment' => '{% render "name", value: item.name %}',
] as $where => $source) {
    test("escape.$where", fn () => same(SAFE, html($source, ['name' => EVIL], [template('{{ value }}', ['value' => Type::string()], 'name')])));
}
test('escape.tablerow', fn () => same("<table><tr class=\"row1\">\n<td class=\"col1\">".SAFE."</td></tr>\n</table>", html('<table>{% tablerow x in items limit: 1 %}{{ x.name }}{% endtablerow %}</table>', ['name' => EVIL])));
test('escape.attribute', fn () => same('<a title="'.SAFE.'" data-x=\''.SAFE."'>", html('<a title="{{ item.name }}" data-x=\'{{ item.name }}\'>', ['name' => EVIL])));
test('escape.html-field', fn () => same('&lt;p&gt;Текст&lt;/p&gt;', html('{{ item.text }}')));
test('escape.literal', fn () => same('&lt;b&gt;', html('{{ "<b>" }}')));
test('escape.twice', fn () => same('A &amp;amp; B &amp; C', html('{% assign x = item.name %}{{ x }}', ['name' => 'A &amp; B & C'])));
test('escape.utf8', fn () => ok(mb_check_encoding(html('{{ item.name }}', ['name' => "a\xC3<b>"]), 'UTF-8'), 'неверная кодировка в выводе'));

// --- raw
test('raw.html', fn () => same('<p>Текст</p>', html('{{ item.text | raw }}')));
test('raw.string', function () {
    same('filter.raw', render('{{ item.name | raw }}')->error?->code);
    issues(['filter.type'], '{{ item.name | raw }}');
});
test('raw.literal', fn () => same('filter.raw', render('{{ "<script>" | raw }}')->error?->code));
test('raw.assigned', function () {
    same('<p>Текст</p>', html('{% assign x = item.text | raw %}{{ x }}'));
    // подмена в ветви: имя то же, поле уже не HTML
    same('filter.raw', render('{% assign x = item.text %}{% if item.id %}{% assign x = item.name %}{% endif %}{{ x | raw }}')->error?->code);
    issues(['variable.mixed'], '{% assign x = item.text %}{% if item.id %}{% assign x = item.name %}{% endif %}{{ x | raw }}');
});
test('raw.glued', fn () => same('filter.type', render("{{ item.text | raw | append: item.name }}")->error?->code));
test('raw.attribute', function () {
    refused('output.raw', '<a title="{{ item.text | raw }}">x</a>');
    same('output.raw', render('{% assign x = item.text | raw %}<a title="{{ x }}">x</a>')->error?->code, 'через присваивание');
});

// --- место вывода
foreach ([
    'style-attribute' => ['output.style', '<b style="color:{{ item.name }}">x</b>'],
    'unquoted' => ['output.unquoted', '<b class={{ item.name }}>x</b>'],
    'unquoted-tail' => ['output.unquoted', '<b class=a{{ item.name }}>x</b>'],
    'unquoted-branch' => ['output.unquoted', '<b class={% if item.id %}{{ item.name }}{% endif %}>x</b>'],
    'attribute-name' => ['output.tag', '<b {{ item.name }}>x</b>'],
    'attribute-name-tail' => ['output.tag', '<b data-{{ item.name }}="1">x</b>'],
    'tag-name' => ['output.tag', '<{{ item.name }}>x'],
    'tag-name-cut' => ['html.syntax', '<scr{% if item.id %}{% endif %}ipt>1</script>'],
    'tag-name-tail' => ['output.tag', '<h{{ item.id }}>x'],
    'comment' => ['html.comment', '<!-- {{ item.name }} -->'],
    'block' => ['output.block', '<sx-block type="content" filter="{{ item.name }}"></sx-block>'],
    'script' => ['html.tag', '<script>var x = "{{ item.name }}"</script>'],
    'script-case' => ['html.tag', '<ScRiPt >1</script>'],
    'style' => ['html.tag', '<style>a{color:{{ item.name }}}</style>'],
    'iframe' => ['html.tag', '<iframe src="{{ item.url }}"></iframe>'],
    'svg-animate' => ['html.tag', '<svg><a><animate attributeName="href" values="{{ item.url }}"/></a></svg>'],
    'base' => ['html.tag', '<base href="{{ item.url }}">'],
    'meta' => ['html.tag', '<meta http-equiv="refresh" content="0;url={{ item.url }}">'],
    'handler' => ['html.handler', '<b onclick="f(\'{{ item.name }}\')">x</b>'],
    'handler-static' => ['html.handler', '<b OnClick="f()">x</b>'],
    'handler-slash' => ['html.handler', '<b/onclick="f()">x</b>'],
    'srcdoc' => ['html.handler', '<b srcdoc="{{ item.name }}">x</b>'],
    'comment-trick' => ['html.comment', '<!--><b title="-->{{ item.name }}">'],
    'comment-cut' => ['html.comment', '<!-- -{% if item.id %}{% endif %}-><script>1</script>'],
    'glued-name' => ['html.syntax', '<b data{% if item.id %}{% endif %}x="1">x</b>'],
    'glued-handler' => ['html.handler', '<b on{% if item.id %}{% endif %}click="f()">x</b>'],
    'quote-glue' => ['html.syntax', '<b title="a"onclick="f()">x</b>'],
    'quote-branch' => ['html.branches', '<b title="{% if item.sale %}"{% endif %} class="{{ item.name }}">'],
    'loop-quote' => ['html.branches', '<b {% for x in items %}title="{% endfor %}{{ item.name }}">'],
    'loop-break' => ['html.branches', '{% for x in items %}<b title="{% if x.id %}{% break %}{% endif %}">{% endfor %}{{ item.name }}'],
    'raw-tag' => ['html.tag', '{% raw %}<script>{% endraw %}{{ item.name }}'],
    'open-end' => ['html.syntax', '<b title="{{ item.name }}'],
    'button-in-tag' => ['html.place', '<b title="{% cart_button item %}">x</b>'],
    'fragment-in-tag' => ['html.place', '<b title="{% render "name", value: item.name %}">x</b>'],
    'dead' => ['flow.dead', '{% for x in items %}{% break %}{{ x.name }}{% endfor %}'],
    'break-outside' => ['flow.outside', '{% break %}'],
] as $id => [$code, $source]) {
    test("place.$id", fn () => refused($code, $source, [template('{{ value }}', ['value' => Type::string()], 'name')]));
}
test('place.fragment', fn () => refused('output.style', '{% render "bad", value: item.name %}', [template('<b style="{{ value }}">', ['value' => Type::string()], 'bad')]));
test('place.allowed', function () {
    // обычная вёрстка не должна страдать
    same('<div class="card card--sale" data-id="7"><img src="/thumb/55-60x40.webp" alt="фото" loading=lazy><br/>1 < 2</div>',
        html('<div class="card{% if item.id %} card--sale{% endif %}" data-id="{{ item.id }}"><img src="{{ item.image | thumb: 60, 40 }}" alt="{{ item.image.alt }}" loading=lazy><br/>1 < 2</div>'));
    same('<option selected value="7">', html('<option {% if item.id %}selected {% endif %}value="{{ item.id }}">'));
    same('<option selected value="7">', html('<option{% if item.id %} selected{% endif %} value="{{ item.id }}">'));
    same('<!-- заметка --><b>Плитка</b>', html('<!-- заметка --><b>{{ item.name }}</b>{% comment %}{{ нет }}{% endcomment %}'));
    same('{{ x }}', html('{% raw %}{{ x }}{% endraw %}'));
});

// --- адреса
foreach ([
    'js' => 'javascript:alert(1)', 'case' => 'JaVaScRiPt:alert(1)', 'space' => ' javascript:alert(1)', 'tab' => "java\tscript:alert(1)", 'newline' => "java\nscript:alert(1)",
    'control' => "\x01javascript:alert(1)", 'data' => 'data:text/html,<script>1</script>', 'vbscript' => 'vbscript:x', 'blob' => 'blob:x', 'nbsp' => "\u{00A0}javascript:x",
] as $id => $url) {
    test("url.$id", function () use ($url) {
        foreach (['<a href="{{ item.url }}">', "<a href='{{ item.url }}'>", '<img src="{{ item.url }}">', '<img srcset="{{ item.url }} 1x">', '<form action="{{ item.url }}">', '<svg><use xlink:href="{{ item.url }}"/></svg>', '<img data-src="{{ item.url }}">', '<a href="{{ item.name }}">', '<a href="{% if item.id %}{{ item.url }}{% endif %}">'] as $source) {
            $result = render($source, ['url' => $url, 'name' => $url]);
            ok($result->ok(), "$source {$result->error}");
            ok(!preg_match('~(script|data|blob):~i', $result->html) && str_contains($result->html, '#'), "$source => {$result->html}");
            same(['url.unsafe'], array_map(fn ($n) => $n->code, $result->notices));
        }
    });
}
test('url.good', function () {
    foreach (['/a/b?c=1&d=2', 'https://a.ru/x:y', '//a.ru', 'page', '#x', 'tel:+7900', 'mailto:a@b.ru', 'a/b:c', '?a=b:c', 'tg://resolve?domain=x'] as $url) {
        same('<a href="'.htmlspecialchars($url).'">', html('<a href="{{ item.url }}">', ['url' => $url]));
    }
    same('<a href="tel:+7">', html('<a href="tel:{{ item.name }}">', ['name' => '+7']));
    same('<a href="/s?q=javascript:x">', html('<a href="/s?q={{ item.name }}">', ['name' => 'javascript:x']));
});
foreach ([
    'glued' => ['output.url', '<a href="java{{ item.name }}">'],
    'two' => ['output.url', '<a href="{{ item.name }}{{ item.url }}">'],
    'tail' => ['html.url', '<a href="{{ item.name }}script:alert(1)">'],
    'static' => ['html.url', '<a href="javascript:alert(1)">'],
    'static-entity' => ['html.url', '<a href="javascript&#58;alert(1)">'],
    'static-entity-cut' => ['html.url', '<a href="java&#{% if item.id %}{% endif %}115;cript:x">'],
    'static-entity-open' => ['html.url', '<a href="javascript&#58alert(1)">'],
    'static-entity-named' => ['html.url', '<a href="java&Tab;script&colon;alert(1)">'],
    'static-unquoted' => ['html.url', '<a href=javascript:alert(1)>'],
    'static-newline' => ['html.url', "<a href=\"java\nscript:alert(1)\">"],
    'branch-entity' => ['html.branches', '<a href="{% if item.id %}javascript&#{% else %}{{ item.url }}{% endif %}58;alert(1)//">'],
    'branch-colon' => ['html.url', '<a href="{% if item.id %}javascript{% else %}/x{% endif %}:alert(1)">'],
    'branch-output' => ['output.url', '<a href="{% if item.id %}javascript{% else %}/x{% endif %}{{ item.name }}">'],
    'static-data' => ['html.url', '<a href="data:text/html,1">'],
    'data-image-output' => ['output.url', '<img src="data:image/png;base64,{{ item.name }}">'],
] as $id => [$code, $source]) {
    test("url.template.$id", fn () => refused($code, $source));
}

// --- рабочие элементы и файлы
test('element.record', function () {
    $host = new TestHost;
    $result = render('{% cart_button item class: "card__buy", label: "Купить" %}', [], [], null, $host);
    ok($result->ok(), (string) $result->error);
    same([['cart_button', 7, ['class' => 'card__buy', 'label' => 'Купить']]], $host->calls);
});
foreach ([
    'number' => ['element.record', '{% cart_button 101 %}'],
    'string' => ['element.record', '{% cart_button "7" %}'],
    'empty' => ['element.record', '{% cart_button %}'],
    'id' => ['element.argument', '{% cart_button item id: 101 %}'],
    'onclick' => ['element.argument', '{% cart_button item onclick: "x" %}'],
] as $id => [$code, $source]) {
    test("element.$id", fn () => refused($code, $source));
}
test('element.foreign', function () {
    foreach (['item.image', 'item.id', 'item.props.city', 'items'] as $other) {
        same('record.foreign', render("{% cart_button $other %}")->error?->code, $other);
        issues(['element.record'], "{% cart_button $other %}");
    }
});
test('element.class', fn () => same('element.argument', render('{% cart_button item class: item.name %}', ['name' => 'x" onclick="y'])->error?->code));
test('thumb.foreign', function () {
    foreach (['item.id', 'item', 'item.name', '55', 'item.image.src'] as $other) {
        same('record.foreign', render("<img src=\"{{ $other | thumb: 1, 1 }}\">")->error?->code, $other);
        issues(['filter.type'], "<img src=\"{{ $other | thumb: 1, 1 }}\">");
    }
});
test('thumb.size', fn () => same('filter.thumb', render('<img src="{{ item.image | thumb: 99999, 1 }}">')->error?->code));

// --- данные
test('data.hidden', function () {
    same('', html('{{ item.purchase_price }}{{ item.ref }}{{ item["purchase_price"] }}'), 'лишнее поле источника');
    issues(['field.unknown', 'field.unknown'], '{{ item.purchase_price }}{{ item.ref }}');
});
test('data.object', function () {
    $secret = new class { public string $password = 'x'; public function __toString() { return 'secret'; } };
    foreach (['name' => $secret, 'tags' => [$secret], 'image' => $secret, 'count' => fn () => 1] as $field => $value) {
        same('data.type', render('{{ item.name }}', [$field => $value])->error?->code, $field);
    }
});
test('data.internals', function () {
    foreach (['self', 'self.item.name', 'forloop', 'sx', 'item.text.html', 'item.text.ready'] as $path) {
        ok(render("{{ $path }}")->html === '' || $path === 'self.item.name', $path);
        ok(!check("{{ $path }}")->ok(), "$path прошёл проверку");
    }
});
test('fragment.site', function () {
    refused('fragment.unknown', '{% render "other-site" %}');
    refused('fragment.unknown', '{% render "../../etc/passwd" %}');
});
test('fragment.isolated', fn () => same('[]', html('{% assign secret = "x" %}{% render "f" %}', [], [template('[{{ secret }}{{ item.name }}]', [], 'f')])));
test('fragment.loop', function () {
    refused('fragment.loop', '{% render "a" %}', [template('{% render "a" %}', [], 'a')]);
    refused('fragment.loop', '{% render "a" %}', [template('{% render "b" %}', [], 'a'), template('{% render "a" %}', [], 'b')]);
});
test('source.encoding', function () {
    refused('source.encoding', "<b title=\"a\x00\">");
    refused('source.encoding', "\xC3(");
});

// --- элементы списка в обёртке: готовый HTML платформы
test('markup.text', fn () => same('<ul><li>1</li></ul>', (string) engine()->render(template('<ul>{{ items }}</ul>', ['items' => Type::markup()]), ['items' => '<li>1</li>'], new TestHost)->html));
test('markup.attribute', function () {
    $template = template('<b title="{{ items }}">', ['items' => Type::markup()]);
    same('output.raw', engine()->render($template, ['items' => '<li>1</li>'], new TestHost)->error?->code);
    same(['output.raw'], array_map(fn ($issue) => $issue->code, engine()->check($template)->issues));
});
test('block.attribute', fn () => refused('block.place', '<b title="<sx-block type=1></sx-block>">x</b>'));
