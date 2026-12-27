<?php
/**
 * Свои шапка и подвал против штатных: одна страница типового сайта (example-area.php), запрос через HTTP, по очереди, медиана.
 * Штатные — у копии без пакета (8095): мест она не видит, поэтому обе страницы спрашиваются вперемешку и делят занятость компьютера поровну.
 */
$db = new PDO('mysql:host=db;dbname=skeeks_local;charset=utf8mb4', 'skeeks', 'skeeks', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->query("SELECT cms_site_id FROM cms_site_domain WHERE domain='romashka.localhost'")->fetchColumn() or exit("FAIL сначала example-area.php\n");
foreach (['new', 'off'] as $copy) { // сайты могли собрать заново, а кеш копий об этом не знает
    exec("rm -rf /app/$copy/frontend/runtime/cache");
}
$ask = function (int $port, bool $phone) {
    $curl = curl_init("http://127.0.0.1:$port/uslugi/kvartiry");
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: romashka.localhost'], CURLOPT_USERAGENT => $phone ? 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148' : 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/140', CURLOPT_TIMEOUT => 20]);
    $html = curl_exec($curl);
    curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200 || throw new Exception("$port: ".curl_getinfo($curl, CURLINFO_RESPONSE_CODE));

    return [curl_getinfo($curl, CURLINFO_STARTTRANSFER_TIME) * 1000, $html];
};
$questions = fn () => (int) $db->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetchColumn(1);
$median = function (array $list) { sort($list); return $list[intdiv(count($list), 2)]; };
$cases = ['компьютер, штатные' => [8095, false], 'компьютер, свои' => [8094, false], 'телефон, штатные' => [8095, true], 'телефон, свои' => [8094, true]];
$times = $sql = [];
for ($round = -8; $round < 80; $round++) { // первые круги — прогрев всех процессов сервера
    $order = array_keys($cases);
    shuffle($order);
    foreach ($order as $name) {
        [$port, $phone] = $cases[$name];
        $from = $questions();
        [$time, $html] = $ask($port, $phone);
        $asked = $questions() - $from - 1;
        str_contains($html, 'class="rm-foot"') === ($port === 8094) || throw new Exception("не та страница: $name");
        if ($round >= 0) {
            $times[$name][] = $time;
            $sql[$name][] = $asked;
        }
    }
}
echo "  | страница | ответ, мс | запросов\n";
foreach ($cases as $name => $_) {
    printf("  | %s | %.1f | %d\n", $name, $median($times[$name]), $median($sql[$name]));
}
$bad = false;
foreach (['компьютер', 'телефон'] as $device) {
    $slower = $median($times["$device, свои"]) / $median($times["$device, штатные"]);
    if ($slower > 1.15) {
        printf("FAIL %s: свои шапка и подвал медленнее штатных в %.2f раза\n", $device, $slower);
        $bad = true;
    }
}
exit($bad ? 1 : 0);
