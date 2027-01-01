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
    'POST показывает черновик' => [$P, "(\$_SERVER['REQUEST_METHOD'] ?? '') === \$method && \$request->getMethod() === \$method", 'true', 'rest.link'],
    'база пишет' => ['ReadOnlyDatabase.php', "        \$db->pdo->exec('SET SESSION TRANSACTION READ ONLY');", '', 'rest.isolation'],
    'база пишет, и этого не видно' => ['ReadOnlyDatabase.php', "        \$db->pdo->exec('SET SESSION TRANSACTION READ ONLY');\n", "        return;\n", 'rest.isolation'],
    'запрет только на первом соединении' => ['ReadOnlyDatabase.php', "Event::on(Connection::class, Connection::EVENT_AFTER_OPEN, static fn (Event \$event) => self::secure(\$event->sender));", '', 'rest.isolation'],
    'запись роняет страницу' => ['PreviewCommand.php', "        \$this->cancel();\n", "        return parent::execute();\n", 'rest.isolation'],
    'обработчик снимает запрет' => ['PreviewCommand.php', "!Pcre::match('~transaction|read_only|autocommit|\\bGLOBAL\\b~i', \$sql)", 'true', 'rest.isolation'],
    'замок строки роняет страницу' => ['PreviewCommand.php', "return parent::setSql(is_string(\$sql) ? self::unlocked(\$sql) : \$sql);", 'return parent::setSql($sql);', 'rest.isolation'],
    'запрет не сверяется' => ['ReadOnlyDatabase.php', "self::drop(\$db, 'база не приняла режим «только чтение»');", '', 'rest.readonly'],
    'чужая транзакция не замечена' => ['ReadOnlyDatabase.php', '|| $db->getTransaction() ||', '||', 'rest.readonly'],
    'сессия сотрудника' => [$P, "\$app->set('session', new MemorySession);", '', 'rest.employee'],
    'сессия сотрудника перезаписана' => [$P, 'session_abort();', '', 'rest.employee'],
    'вход сотрудника' => [$P, '$app->user->setIdentity(null);', '', 'rest.employee'],
    'куки посетителя' => [$P, '$_COOKIE = [];', '', 'rest.employee'],
    'куки в коллекции запроса' => [$P, '$cookies->removeAll();', '', 'rest.employee'],
    'черновой скрипт на домене сайта' => [$P, '$sandbox and self::sandbox($app->response);', '', 'rest.sandbox'],
    'песочница у всех просмотров' => [$P, '$sets->hasNewScripts($set) ||', 'true ||', 'rest.sandbox'],
    'быстрый сайт без песочницы' => [$P, " || \$app->get('siteBlocks')->scriptOutput()?->isGuarded() !== false", '', 'rest.sandbox'],
    'общие без блоков не видны' => [$P, "        \$app->get('siteBlocks');\n        \$drafts->themes()", "        \$drafts->themes()", 'rest.shared'],
    'тема без показа текстом' => [$P, "            throw new \\DomainException('Предпросмотр не открывается: тема", "            return; throw new \\DomainException('Предпросмотр не открывается: тема", 'rest.theme.old'],
    'песочница пускает к сайту' => [$P, 'sandbox allow-scripts;', 'sandbox allow-scripts allow-same-origin;', 'rest.sandbox'],
    'песочница без обычного заголовка' => [$P, "        header(\$policy, false);\n        if", "        if", 'rest.sandbox'],
    'песочница без последнего слова' => [$P, "static function () use (\$policy) { header(\$policy, false); }", 'static function () {}', 'rest.sandbox'],
    'последнее слово не дали' => [$P, "throw new \\DomainException('Предпросмотр не открывается: сервер", "new \\DomainException('Предпросмотр не открывается: сервер", 'rest.sandbox'],
    'песочница заменяет чужие правила' => [$P, "use (\$policy) { header(\$policy, false); }", "use (\$policy) { header(\$policy, true); }", 'rest.sandbox'],
    'правила сервера теряются' => [$P, "\$response->headers->add('Content-Security-Policy', \$m[1]);", '', 'rest.sandbox'],
    'стили темы с черновиком файлом' => [$P, '$theme->inlineTemplateCss();', '', 'rest.theme.files'],
    'скрипты черновика файлом' => [$P, "'sandbox' => \$sandbox, ", '', 'rest.assets'],
    'письма уходят' => [$P, '$event->isValid = false;', '', 'rest.isolation'],
    'задания уходят' => [$P, '$event->handled = true;', '', 'rest.isolation'],
    'черновик считается правкой' => ['Drafts.php', "\$record->setOldAttribute(\$field, (string) \$text);", '', 'rest.isolation'],
    'просмотр держит замок текста' => [$P, '$app->siteRevisions->enabled = false;', '', 'rest.busy'],
    'общий кеш' => [$P, "\$app->set('cache', new ArrayCache);", '', 'rest.isolation'],
    'куки ответа' => [$P, '$response->getCookies()->removeAll();', '', 'rest.isolation'],
    'счётчики' => [$P, "'countersContent' => fn () => '',", '', 'rest.isolation'],
    'счётчики в head' => [$P, "Pcre::replace('~<(script|noscript)\\b.*?</\\1\\s*>~is', '', (string) \$html)", '$html', 'rest.isolation'],
    'ответ хранится' => [$P, "\$response->headers->set('Cache-Control', 'private, no-store, max-age=0');", '', 'rest.scenario'],
    'страница для поисковика' => [$P, "\$response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');", '', 'rest.scenario'],
    'адрес уходит дальше' => [$P, "\$response->headers->set('Referrer-Policy', 'no-referrer');", '', 'rest.scenario'],
    'токен в адресах страницы' => [$P, '$request->setUrl($path.($query', '($path.($query', 'rest.isolation'],
    'тема без черновика' => [$P, '$drafts->themes() and self::theme($app, $drafts->themes());', '', 'rest.scenario'],
    'каталог магазина падает' => [$P, '$now === false || !class_exists(CanUrl::class) ? false : new SilentCanUrl', 'false', 'whole.gvozd.localhost', 'whole'],
    'момент из ссылки не действует' => [$P, "'at' => \$link->at", "'at' => null", 'rest.date'],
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
    foreach (array_filter($mutations, fn ($name) => !getenv('SX_MUTATION') || str_contains($name, getenv('SX_MUTATION')), ARRAY_FILTER_USE_KEY) as $name => $mutation) {
        [$file, $from, $to, $test] = $mutation;
        $code = file_get_contents($src.$file);
        if (substr_count($code, $from) !== 1) {
            echo "НЕТ МЕСТА  $name: в $file искомое встречается ".substr_count($code, $from)." раз\n";
            $bad++;
            continue;
        }
        file_put_contents($src.$file, str_replace($from, $to, $code));
        try {
            $log = (string) shell_exec('cd '.escapeshellarg(dirname(__DIR__, 2)).' && php -l '.escapeshellarg($src.$file).' && SX_ONLY='.$test.' timeout 40 php tests/stand/'.($mutation[4] ?? 'rest').'.php 2>&1');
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
