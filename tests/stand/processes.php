<?php
// Кеш между процессами: на сайте одну страницу показывают одни процессы PHP, а запись сохраняют другие.
$folder = sys_get_temp_dir().'/sxblk-shared-'.getmypid();
mkdir($folder);
putenv("SX_CACHE=$folder/cache");
$id = Fixture::$ids['first'];
view('line', 'content', '{{ item.name }}');
$html = block(news("view=\"line\" ids=\"$id\""));

$start = function (string ...$arguments) use ($folder) {
    $process = proc_open([PHP_BINARY, __DIR__.'/worker.php', (string) Fixture::$site->id, ...$arguments], [1 => ['pipe', 'w'], 2 => ['file', "$folder/errors", 'a']], $pipes);

    return function () use ($process, $pipes, $arguments): string {
        $out = stream_get_contents($pipes[1]);
        same(0, proc_close($process), implode(' ', $arguments).": $out");

        return $out;
    };
};
$look = fn () => array_slice(json_decode($start('show', $html)(), true, 8, JSON_THROW_ON_ERROR), 0, 2);

test('processes.save', function () use ($look, $start, $id) {
    same(['Первая', false], $look(), 'первый процесс заполняет');
    same(['Первая', true], $look(), 'второй берёт готовое');
    $start('save', (string) $id, 'Изменена')();
    same(['Изменена', false], $look(), 'после сохранения в третьем четвёртый видит новое');
    same(['Изменена', true], $look());
});
test('processes.transaction', function () use ($look, $start, $id, $folder) {
    foreach (['commit' => 'Завершена', 'rollback' => 'Отменена'] as $end => $name) {
        $before = $look()[0];
        $file = "$folder/$end";
        $wait = $start('transaction', (string) $id, $name, $file, $end);
        for ($i = 0; $i < 400 && !is_file("$file.saved"); $i++) {
            usleep(25000);
            clearstatcache();
        }
        same([$before, false], $look(), "$end: сохранено, но не завершено — видно прежнее, и оно ложится в кеш");
        same([$before, true], $look());
        touch("$file.go");
        $wait();
        same([$end === 'commit' ? $name : $before, false], $look(), "$end: после завершения кеш сброшен ещё раз");
    }
});
test('processes.raw', function () use ($look, $start, $id) {
    // правка мимо моделей событий не вызывает: прежнее держится до срока — так и написано в README
    $before = $look()[0];
    $look();
    $start('raw', (string) $id, 'Мимо моделей')();
    same([$before, true], $look());
});
exec('rm -rf '.escapeshellarg($folder));
putenv('SX_CACHE');
