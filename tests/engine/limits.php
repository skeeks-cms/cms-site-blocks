<?php
use skeeks\siteblocks\template\{Budget, Limits, Type};

/** Показ останавливается своим пределом, быстро и без лишней памяти. */
function stopped(string $code, string $source, array $over = [], array $fragments = [], float $seconds = 1.5, int $megabytes = 48): void
{
    gc_collect_cycles();
    memory_reset_peak_usage();
    $memory = memory_get_usage();
    $time = microtime(true);
    $result = render($source, $over, $fragments);
    $time = microtime(true) - $time;
    $memory = (memory_get_peak_usage() - $memory) / 1048576;
    same($code, $result->error?->code, substr($source, 0, 120).' '.$result->error);
    same('', $result->html);
    printf("  остановлен за %.0f мс, память %.1f МБ\n", $time * 1000, $memory);
    ok($time < $seconds, sprintf('%.2f с', $time));
    ok($memory < $megabytes, sprintf('%.0f МБ', $memory));
}
$loops = fn (string $body, int $n = 3, int $to = 1000) => str_repeat("{% for i in (1..$to) %}", $n).$body.str_repeat('{% endfor %}', $n);
$big = str_repeat('я', 15000); // 30 КБ

test('limit.loops', fn () => stopped('limit.steps', $loops('')));
test('limit.loops.text', fn () => stopped('limit.steps', $loops('{{ i }}')));
test('limit.range', fn () => stopped('limit.steps', '{% for i in (1..999999999999) %}{% endfor %}'));
test('limit.range.reversed', fn () => stopped('limit.steps', '{% for i in (1..999999999999) reversed %}{% endfor %}'));
test('limit.range.print', fn () => same('output.type', render('{{ (1..999999999999) }}')->error?->code));
test('limit.range.table', fn () => stopped('limit.steps', '<table>{% tablerow i in (1..999999999999) cols: 3 %}{% endtablerow %}</table>'));
test('limit.double', fn () => stopped('limit.string', '{% assign x = "0123456789" %}{% for i in (1..60) %}{% assign x = x | append: x %}{% endfor %}'));
test('limit.replace', function () use ($big) {
    // стандартная функция движка на этом роняла PHP
    stopped('limit.string', '{{ item.name | replace: "я", item.name }}', ['name' => $big]);
    stopped('limit.string', '{% assign x = "aaaaaaaaaaaaaaaa" %}{% for i in (1..9) %}{% assign x = x | replace: "a", x %}{% endfor %}');
});
test('limit.join', fn () => stopped('limit.string', '{{ item.tags | join: item.name }}', ['name' => $big, 'tags' => array_fill(0, 5000, 'a')]));
test('limit.text', fn () => stopped('limit.output', '{% for i in (1..30000) %}'.str_repeat('0123456789', 6000).'{% endfor %}'));
test('limit.raw-tag', fn () => stopped('limit.output', '{% for i in (1..30000) %}{% raw %}'.str_repeat('0123456789', 6000).'{% endraw %}{% endfor %}'));
test('limit.output', fn () => stopped('limit.output', '{% for i in (1..30000) %}{{ item.name }}{% endfor %}', ['name' => $big]));
test('limit.output.escaped', fn () => stopped('limit.output', '{% for i in (1..30000) %}{{ item.name }}{% endfor %}', ['name' => str_repeat('"', 60000)]));
test('limit.output.raw', fn () => stopped('limit.output', '{% for i in (1..30000) %}{{ item.text | raw }}{% endfor %}', ['text' => str_repeat('<p>1</p>', 10000)]));
test('limit.output.element', fn () => stopped('limit.output', '{% for i in (1..30000) %}{% cart_button item class: "'.str_repeat('a', 190).'" %}{% endfor %}'));
test('limit.output.fragment', fn () => stopped('limit.output', '{% for i in (1..30000) %}{% render "f" %}{% endfor %}', [], [template(str_repeat('0123456789', 6000), [], 'f')]));
test('limit.fragments', function () {
    // каждый вызывает следующий по 10 раз: 10^8
    $fragments = [];
    for ($i = 0; $i < 9; $i++) {
        $fragments[] = template($i < 8 ? str_repeat('{% render "f'.($i + 1).'" %}', 10) : 'x', [], "f$i");
    }
    stopped('limit.steps', '{% render "f0" %}', [], $fragments);
});
test('limit.work', function () use ($big) {
    // цена функции растёт с длиной строки
    $cost = fn (string $name) => render('{% assign x = item.name | upcase %}', ['name' => $name])->steps;
    ok($cost($big) >= $cost('я') + 29, 'функция на 30 КБ стоит '.$cost($big).' шагов');
    // дорогие действия без вывода
    stopped('limit.steps', '{% for i in (1..90000) %}{{ item.name | upcase | downcase | replace: "я", "ю" | truncate: 1 }}{% endfor %}', ['name' => $big]);
    stopped('limit.steps', '{% for i in (1..90000) %}{% if '.implode(' and ', array_fill(0, 3000, 'item.name != "x"')).' %}{% endif %}{% endfor %}');
    stopped('limit.steps', '{% for i in (1..90000) %}{{ item.text | strip_html | truncate: 1 }}{% endfor %}', ['text' => str_repeat('<p>1</p>', 100000)]);
});
test('limit.assign', fn () => stopped('limit.engine', implode('', array_map(fn ($i) => "{% assign x$i = item.name | append: $i %}", range(1, 1200))), ['name' => $big]));
test('limit.input', fn () => stopped('limit.string', '{{ item.text | strip_html }}', ['text' => str_repeat('a', 2200000)]));
test('limit.template', fn () => stopped('limit.template', str_repeat('a', 70000)));
test('limit.depth', function () {
    foreach ([str_repeat('{% if item.id %}', 2300).'x'.str_repeat('{% endif %}', 2300), '{{ '.str_repeat('item[', 10000).'1'.str_repeat(']', 5000).' }}', '{{ '.str_repeat('(', 20000).' }}', str_repeat('{% for i in (1..1) %}', 200).str_repeat('{% endfor %}', 200)] as $source) {
        $result = render($source);
        ok(!$result->ok() && in_array($result->error->code, ['limit.depth', 'syntax'], true), substr($source, 0, 40).' '.$result->error);
        ok(!check($source)->ok(), 'проверка');
    }
});
test('limit.time', function () {
    $result = render('{% for i in (1..90000) %}{{ i }}{% endfor %}', [], [], new Limits(steps: 10 ** 9, outputBytes: 10 ** 9, seconds: 0.02));
    same('limit.time', $result->error?->code);
});
test('limit.page', function () {
    // один расход на все блоки страницы
    $budget = new Budget(new Limits(outputBytes: 1000));
    $engine = engine();
    $codes = [];
    for ($i = 0; $i < 5; $i++) {
        $codes[] = $engine->render(template(str_repeat('a', 300), [], "b$i"), [], new TestHost, $budget)->error?->code;
    }
    same([null, null, null, 'limit.output', 'limit.output'], $codes);
});
test('page.survives', function () {
    // ошибка любого вида — пустой результат с причиной, следующий блок работает
    $engine = engine();
    $broken = new class extends Exception {};
    $host = new class ($broken) implements skeeks\siteblocks\template\RenderHost {
        public function __construct(private Exception $e) {}
        public function thumb(array $image, int $width, int $height, ?string $crop = null): string { throw $this->e; }
        public function element(string $name, array $record, array $args): string { throw new TypeError('x'); }
    };
    foreach (['{{ item.image | thumb: 1, 1 }}', '{% cart_button item %}', '{% if %}', '{{', '{% if item.name > 3 %}{% endif %}', '{% endfor %}', '{{ item.name | truncate }}', '{{ item.name | truncate: b: 1 }}', '{{ 5 | modulo: 0 }}'] as $source) {
        $result = $engine->render(template($source), ['item' => item()], $host);
        ok(!$result->ok() && $result->html === '', $source);
    }
    same('Плитка', $engine->render(template('{{ item.name }}'), ['item' => item()], $host)->html);
});

test('limit.page.total', function () {
    // у блока свой предел, у страницы — общий
    $page = new Budget(new Limits(steps: 100));
    $codes = [];
    for ($i = 0; $i < 4; $i++) {
        $codes[] = engine()->render(template('{% for i in (1..15) %}{{ i }}{% endfor %}'), ['item' => item(), 'items' => []], new TestHost, new Budget(new Limits, $page))->error?->code;
    }
    same(null, $codes[0]);
    same('limit.steps', end($codes));
});
