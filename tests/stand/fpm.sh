#!/usr/bin/env bash
# Тот же стенд на MySQL 8 и php-fpm за nginx — как у многих сайтов. Данные — с уже поднятого стенда SX_FROM.
#   SX_FROM=sxhd SX_STAND=sxhm SX_PORT=8164 bash tests/stand/fpm.sh       поднять и прогнать наборы, которым важны база и сервер
#   SX_STAND=sxhm bash tests/stand/fpm.sh down                            убрать всё своё
cd "$(dirname "$0")/../.." || exit 1
export MSYS_NO_PATHCONV=1
S="${SX_STAND:?имя стенда}"
if [ "$1" = down ]; then docker rm -f $S-nginx $S-php $S-db 2>/dev/null; docker network rm $S-net 2>/dev/null; exit 0; fi
docker network inspect $S-net >/dev/null 2>&1 || docker network create $S-net >/dev/null
if ! docker inspect $S-db >/dev/null 2>&1; then
    docker run -d --pull never --name $S-db --network $S-net --network-alias db --tmpfs /var/lib/mysql:size=2200m \
        -e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=skeeks_local -e MYSQL_USER=skeeks -e MYSQL_PASSWORD=skeeks mysql:8.0 \
        --skip-log-bin --performance-schema=OFF --innodb-buffer-pool-size=256M --innodb-flush-log-at-trx-commit=0 --default-authentication-plugin=mysql_native_password --character-set-server=utf8mb4 >/dev/null || exit 1
    until docker exec $S-db mysql -h127.0.0.1 -uskeeks -pskeeks skeeks_local -e 'select 1' >/dev/null 2>&1; do sleep 1; done
    docker exec "${SX_FROM:?откуда данные}-db" mysqldump -uroot -proot --single-transaction --skip-comments skeeks_local | sed '/^\/\*M!/d; s/`PAGE_COMPRESSED`=.ON.//' \
        | (echo 'SET FOREIGN_KEY_CHECKS=0;'; cat) | docker exec -i $S-db mysql -uroot -proot skeeks_local 2>&1 | grep -v 'Using a password' && exit 1
    docker exec $S-db mysql -uroot -proot -e "GRANT ALL ON *.* TO 'skeeks'@'%'" 2>/dev/null
fi
bash tests/stand/up.sh || exit 1
# Вместо встроенного сервера на 8094 — php-fpm и nginx в той же сети: испытания об этом не знают. Файлы сайта отдаёт тот же PHP: у nginx их нет.
docker exec $S-php sh -c 'for p in /proc/[0-9]*; do tr "\0" " " < $p/cmdline 2>/dev/null | grep -q "^php .*-S 0.0.0.0:8094" && kill -9 ${p#/proc/}; done
    for p in /proc/[0-9]*; do tr "\0" " " < $p/cmdline 2>/dev/null | grep -q "^php-fpm: master" && kill ${p#/proc/}; done; sleep 0.5
    printf "[global]\nerror_log=/tmp/fpm.log\n[www]\nuser=www-data\ngroup=www-data\nlisten=127.0.0.1:9000\npm=static\npm.max_children=6\nclear_env=no\nphp_admin_value[short_open_tag]=1\nphp_admin_value[memory_limit]=512M\n" > /tmp/fpm.conf
    cat > /app/new/fpm.php <<"X"
<?php
$file = __DIR__."/frontend/web".rawurldecode((string) parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH));
if (is_file($file) && !str_ends_with($file, ".php")) {
    header("Content-Type: ".(["css" => "text/css", "js" => "text/javascript"][pathinfo($file, PATHINFO_EXTENSION)] ?? mime_content_type($file)));
    readfile($file);
    return;
}
$_SERVER["SCRIPT_FILENAME"] = __DIR__."/frontend/web/index.php";
require $_SERVER["SCRIPT_FILENAME"];
X
    chown -R www-data:www-data /app/new/frontend /app/new/console /app/new/runtime /app/new/tmp /app/state; chown www-data /app/new
    php-fpm -D -y /tmp/fpm.conf' || exit 1
docker rm -f $S-nginx >/dev/null 2>&1
docker run -d --pull never --name $S-nginx --network container:$S-php --entrypoint sh nginx:1.28-alpine -c 'printf "server { listen 8094; client_max_body_size 20m; location / { fastcgi_pass 127.0.0.1:9000; include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /app/new/fpm.php; fastcgi_param SCRIPT_NAME /index.php; fastcgi_param SERVER_NAME \$host; fastcgi_param HTTP_HOST \$http_host; } }" > /etc/nginx/conf.d/default.conf; exec nginx -g "daemon off;"' >/dev/null || exit 1
sleep 1; code=0
docker exec $S-php php -r '$d = new PDO("mysql:host=db;dbname=skeeks_local", "skeeks", "skeeks"); echo "база ", $d->query("select version()")->fetchColumn(), ", ответ сервера: ";'
docker exec $S-php sh -c 'curl -s -o /dev/null -w "%{http_code}\n" -H "Host: stand.test" http://127.0.0.1:8094/'
for s in ${SX_SUITES-area logos sarea places record sets api form lists meta cache kept}; do
    docker exec -u www-data -e HOME=/tmp $S-php sh -c "cd /app/new/vendor/skeeks/cms-site-blocks && timeout 170 php tests/stand/run.php $s" > tests/var/fpm_$s.log 2>&1 || code=1
    echo "=== $s"; grep -hE '^(FAIL|(PHP )?Fatal|пройдено)' tests/var/fpm_$s.log
done
for s in ${SX_RACES-race prace}; do docker exec -u www-data -e HOME=/tmp $S-php sh -c "cd /app/new/vendor/skeeks/cms-site-blocks && timeout 100 php tests/stand/run.php $s" > tests/var/fpm_$s.log 2>&1 || code=1; echo "=== $s"; grep -hE '^(FAIL|пройдено)' tests/var/fpm_$s.log; done
# Каталог магазина (skeeks/cms-eav-query-filter-handler) строгой группировки MySQL 8 не выдерживает и без пакета: 500. Такие сайты живут без неё.
docker exec $S-db mysql -uroot -proot -e "SET GLOBAL sql_mode=REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY', '')" 2>/dev/null
for s in ${SX_HTTP:-whole rest prest forms dealers visitor}; do
    # forms и visitor сверяют три копии сайта и сбрасывают кеш каждой, а две из них работают от root.
    [ $s = forms ] || [ $s = visitor ] && U=root || U=www-data
    docker exec -u $U -e HOME=/tmp $S-php sh -c "cd /app/new/vendor/skeeks/cms-site-blocks && timeout 280 php tests/stand/$s.php" > tests/var/fpm_$s.log 2>&1 || code=1
    echo "=== $s"; grep -hE '^(FAIL|(PHP )?Fatal|пройдено|  \|)' tests/var/fpm_$s.log
done
exit $code
