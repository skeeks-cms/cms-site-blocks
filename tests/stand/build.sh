#!/bin/sh
# Внутри контейнера: три копии сайта из одного кода. /app/new — с пакетом, /app/off — без пакета, /app/base — прежние ядро и тема.
set -e
# pkill в образе нет
for p in /proc/[0-9]*; do if tr "\0" " " < $p/cmdline 2>/dev/null | grep -q "^php .*-S 0.0.0.0"; then kill -9 ${p#/proc/} 2>/dev/null || true; fi; done
if [ ! -d /app/new ]; then
    A=/app/new
    mkdir -p $A/frontend/web/assets $A/frontend/web/uploads $A/frontend/runtime $A/console/runtime $A/runtime $A/tmp $A/vendor/skeeks $A/vendor/brick $A/vendor/keepsuit
    # Папка сайта и картинки тем — без копий: они занимают сотни мегабайт, а проверяется HTML.
    cd /ro/app
    tar c --exclude=frontend/web --exclude=common/themes --exclude=frontend/runtime --exclude=console/runtime common config console frontend yii composer.json 2>/dev/null | tar x -C $A
    cp frontend/web/index.php $A/frontend/web/
    ln -s /ro/app/common/themes $A/common/themes
    for d in /ro/vendor/*; do
        n=${d##*/}
        case $n in skeeks|composer|autoload.php|yiisoft|npm-asset|brick|keepsuit) ;; *) ln -s $d $A/vendor/$n;; esac
    done
    # Пути пакетов Yii считает от своего extensions.php.
    mkdir $A/vendor/yiisoft
    for d in /ro/vendor/yiisoft/*; do [ -d $d ] && ln -s $d $A/vendor/yiisoft/${d##*/} || cp $d $A/vendor/yiisoft/; done
    # Тема ждёт эту библиотеку из npm, в томе она лежит под bower; нет и там — для HTML хватает имени.
    mkdir -p $A/vendor/npm-asset
    [ -d /ro/vendor/npm-asset ] && cp -r /ro/vendor/npm-asset/. $A/vendor/npm-asset/
    mkdir -p $A/vendor/npm-asset/underscore
    [ -s $A/vendor/npm-asset/underscore/underscore-min.js ] || cp /ro/vendor/bower-asset/underscore/underscore-min.js $A/vendor/npm-asset/underscore/ 2>/dev/null || touch $A/vendor/npm-asset/underscore/underscore-min.js
    cp -r /ro/vendor/composer /ro/vendor/autoload.php $A/vendor/
    for d in /ro/vendor/skeeks/*; do
        n=${d##*/}
        case $n in cms|cms-theme-unify-v2|cms-mcp|cms-search|cms-module-form2|cms-shop|theme-unify-shop) ;; *) if [ -d /ro/shared/skeeks/$n ]; then ln -s /ro/shared/skeeks/$n $A/vendor/skeeks/$n; else ln -s $d $A/vendor/skeeks/$n; fi;; esac
    done
    cp -a /app/new /app/off
    cp -a /app/new /app/base
fi
T=/wt/cms-site-blocks/tests/stand
rm -rf /tmp/wt; mkdir -p /tmp/wt
for n in cms cms-theme-unify-v2 cms-mcp cms-search cms-module-form2 cms-shop theme-unify-shop; do (cd /wt/$n && tar c src *.php composer.json 2>/dev/null) | (mkdir -p /tmp/wt/$n && tar x -C /tmp/wt/$n) & done
wait
for s in new off base; do
    A=/app/$s
    for n in cms cms-theme-unify-v2 cms-mcp cms-search cms-module-form2 cms-shop theme-unify-shop; do
        rm -rf $A/vendor/skeeks/$n
        if [ $s = base ]; then cp -r /base/$n $A/vendor/skeeks/$n; else cp -r /tmp/wt/$n $A/vendor/skeeks/$n; fi
    done
    cp $T/global.php $T/router.php $A/
    cp $T/main-dev.php $A/config/common/main-dev.php
    # Панель отладки Yii меняет HTML и время каждой страницы.
    echo '<?php return [];' > $A/config/web/main-dev.php
    rm -rf $A/frontend/runtime/cache $A/console/runtime/cache $A/runtime/cache
    php $T/plan.php $A $s
done
rm -rf /app/new/vendor/skeeks/cms-site-blocks
mkdir -p /app/new/vendor/skeeks/cms-site-blocks
(cd /wt/cms-site-blocks && tar c composer.json src tests examples) | tar x -C /app/new/vendor/skeeks/cms-site-blocks
cp -r /app/new/vendor/skeeks/cms-site-blocks/tests/vendor/keepsuit/. /app/new/vendor/keepsuit/
cp -r /app/new/vendor/skeeks/cms-site-blocks/tests/vendor/brick/. /app/new/vendor/brick/
cd /app/new && php yii migrate/up --interactive=0 > /tmp/migrate.log 2>&1 || { tail -20 /tmp/migrate.log; exit 1; }
tail -1 /tmp/migrate.log
# Как при обновлении настоящего сайта: администраторы получают право на скрипты.
php yii rbac/init > /tmp/rbac.log 2>&1 || { tail -20 /tmp/rbac.log; exit 1; }
for x in "new 8094" "off 8095" "base 8096"; do set -- $x
    cd /app/$1/frontend/web
    PHP_CLI_SERVER_WORKERS=4 nohup php -d opcache.enable_cli=1 -d short_open_tag=1 -d memory_limit=512M -S 0.0.0.0:$2 -t . /app/$1/router.php > /tmp/$1.log 2>&1 &
done
sleep 1
echo "стенд готов"
