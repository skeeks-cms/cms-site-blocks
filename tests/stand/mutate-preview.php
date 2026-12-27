<?php
/**
 * Намеренные поломки ссылки просмотра. Она работает в самом сайте, поэтому поломка ставится в копию пакета, которую показывает сервер
 * стенда, и файл возвращается обратно. По одной: сайт у них общий.
 */
$src = dirname(__DIR__, 2).'/src/preview/';
$P = 'PagePreview.php';
$L = 'PreviewLink.php';
$mutations = [
    'подпись не сверяется' => [$L, "!hash_equals(self::signature(\$set, (int) \$m[2], (int) \$m[3], self::path(\$path)), \$m[4])", 'false', 'rest.link'],
    'срок не сверяется' => [$L, '(int) $m[2] < $now ||', 'false ||', 'rest.link'],
    'слишком долгий срок' => [$L, '|| (int) $m[2] > $now + self::SECONDS', '', 'rest.link'],
    'подпись без страницы' => [$L, "\$until, \$at, \$path]", "\$until, \$at]", 'rest.link'],
    'подпись без сайта' => [$L, "(int) \$set->cms_site_id, (int) \$set->id, \$until", "(int) \$set->id, \$until", 'rest.link'],
    'закрытый набор открывается' => [$L, ", 'status' => CmsSiteChangeSet::OPEN]", ']', 'rest.link'],
    'POST показывает черновик' => [$P, "(\$_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && \$request->getMethod() === 'GET'", 'true', 'rest.link'],
    'обычная транзакция' => ['DraftDatabase.php', "\$db->createCommand('XA START '.\$db->quoteValue('sx-preview-'.bin2hex(random_bytes(12))))->execute();", '$db->pdo->beginTransaction();', 'rest.isolation'],
    'соединение открывается заново' => ['DraftDatabase.php', "\$db->on(Connection::EVENT_AFTER_OPEN, [self::class, 'refuse']);", '', 'rest.isolation'],
    'откат до последних обработчиков' => [$P, "register_shutdown_function(static function () { register_shutdown_function([DraftDatabase::class, 'end']); });", '$app->on(Application::EVENT_AFTER_REQUEST, [DraftDatabase::class, "end"]);', 'rest.isolation'],
    'общий кеш' => [$P, "\$app->set('cache', new ArrayCache);", '', 'rest.isolation'],
    'куки ответа' => [$P, '$response->getCookies()->removeAll();', '', 'rest.isolation'],
    'счётчики' => [$P, "'countersContent' => fn () => '',", '', 'rest.isolation'],
    'счётчики в head' => [$P, "preg_replace('~<(script|noscript)\\b.*?</\\1\\s*>~is', '', (string) \$html)", '$html', 'rest.isolation'],
    'ответ хранится' => [$P, "\$response->headers->set('Cache-Control', 'private, no-store, max-age=0');", '', 'rest.scenario'],
    'страница для поисковика' => [$P, "\$response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');", '', 'rest.scenario'],
    'адрес уходит дальше' => [$P, "\$response->headers->set('Referrer-Policy', 'no-referrer');", '', 'rest.scenario'],
    'токен в адресах страницы' => [$P, '$request->setUrl($path.($query', '($path.($query', 'rest.isolation'],
    'тема без черновика' => [$P, '$themes and self::theme($app, $themes);', '', 'rest.scenario'],
    'момент из ссылки не действует' => [$P, "'at' => \$link->at", "'at' => null", 'rest.date'],
    'ждёт чужой замок минуту' => ['DraftDatabase.php', "\$db->createCommand('SET SESSION innodb_lock_wait_timeout = 3')->execute();", '', 'rest.busy'],
];
$bad = 0;
$serve = function (): void { // без opcache: он две секунды помнил бы прежний файл
    foreach (glob('/proc/[0-9]*') as $process) { // pkill в образе нет
        str_contains((string) @file_get_contents("$process/cmdline"), '0.0.0.0:8094') and posix_kill((int) basename($process), 9);
    }
    exec('sleep 0.2; cd /app/new/frontend/web && PHP_CLI_SERVER_WORKERS=4 nohup php -d opcache.enable_cli=0 -d short_open_tag=1 -d memory_limit=512M -S 0.0.0.0:8094 -t . /app/new/router.php > /tmp/new.log 2>&1 & sleep 0.4');
};
$serve();
try {
    foreach (array_filter($mutations, fn ($name) => !getenv('SX_MUTATION') || str_contains($name, getenv('SX_MUTATION')), ARRAY_FILTER_USE_KEY) as $name => [$file, $from, $to, $test]) {
        $code = file_get_contents($src.$file);
        if (substr_count($code, $from) !== 1) {
            echo "НЕТ МЕСТА  $name: в $file искомое встречается ".substr_count($code, $from)." раз\n";
            $bad++;
            continue;
        }
        file_put_contents($src.$file, str_replace($from, $to, $code));
        try {
            $log = (string) shell_exec('cd '.escapeshellarg(dirname(__DIR__, 2)).' && php -l '.escapeshellarg($src.$file).' && SX_ONLY='.$test.' timeout 40 php tests/stand/rest.php 2>&1');
        } finally {
            file_put_contents($src.$file, $code);
        }
        $caught = str_contains($log, "> $test\n") && str_contains($log, "FAIL $test");
        printf("%s  %s -> %s%s\n", $caught ? 'ЗАМЕЧЕНО' : 'ПРОПУЩЕНО', $name, $test, $caught ? '' : "\n".mb_substr($log, 0, 900));
        $bad += $caught ? 0 : 1;
    }
} finally {
    $serve();
}
echo "\nполомок ".count($mutations).", не замечено $bad\n";
exit($bad ? 1 : 0);
