#!/bin/sh
# Настоящая установка пакета Composer без сети. Хранилище пакетов собирается из уже установленных на стенде, ядро, тема и пакет —
# из рабочих папок. Проверяется то, что на обычном стенде подставлено: загрузка классов, псевдоним, план сборки настроек, миграция, показ.
set -e
P=/app/composer
rm -rf $P; mkdir -p $P/frontend/web/assets $P/frontend/web/uploads $P/frontend/runtime $P/console/runtime $P/runtime $P/tmp
cp -r /app/new/common /app/new/config /app/new/console /app/new/yii $P/ && cp /app/new/frontend/web/index.php $P/frontend/web/
cp -r /app/new/frontend/config $P/frontend/ 2>/dev/null || true
cp /ro/app/configuration.php $P/
rm -f $P/config/.merge-plan.php
# Без подставленных классов и псевдонима: их обязан дать Composer.
printf "<?php\ndefined('YII_DEBUG') or define('YII_DEBUG', false);\ndefined('YII_ENV') or define('YII_ENV', 'prod');\ndefined('ENV') or define('ENV', 'dev');\n" > $P/global.php
sed "/'aliases' =>/d" /wt/cms-site-blocks/tests/stand/main-dev.php > $P/config/common/main-dev.php
php /wt/cms-site-blocks/tests/stand/composer-repo.php $P
cd $P
export COMPOSER_HOME=/tmp/composer-home COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_DISABLE_NETWORK=1
php -d memory_limit=2G -d error_reporting=0 /tmp/composer.phar update --no-interaction --no-progress --no-audit > /tmp/composer.log 2>&1 || { tail -40 /tmp/composer.log; exit 1; }
grep -E "cms-site-blocks|keepsuit" /tmp/composer.log
php /wt/cms-site-blocks/tests/stand/composer-check.php $P
