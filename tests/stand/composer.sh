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
export COMPOSER_HOME=/tmp/composer-home COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_DISABLE_NETWORK=1
# Ядро прежнего выпуска: истории нескольких текстов в нём нет, и отказать обязан сам Composer — из-за требования пакета.
O=/app/composer-old
rm -rf $O; mkdir -p $O
php /wt/cms-site-blocks/tests/stand/composer-repo.php $O old > /dev/null
if (cd $O && php -d memory_limit=2G -d error_reporting=0 /tmp/composer.phar update --dry-run --no-interaction --no-progress --no-audit > /tmp/composer-old.log 2>&1); then
    echo "FAIL composer.old: пакет встал на ядро 6.4.9.109"; exit 1
fi
tr '\n' ' ' < /tmp/composer-old.log | grep -q 'skeeks/cms-site-blocks.* requires skeeks/cms ^6.4.9.110.*6.4.9.109' || { echo "FAIL composer.old: отказ другой"; tail -20 /tmp/composer-old.log; exit 1; }
echo "ядро 6.4.9.109: Composer отказал"
rm -rf $O
cd $P
php -d memory_limit=2G -d error_reporting=0 /tmp/composer.phar update --no-interaction --no-progress --no-audit > /tmp/composer.log 2>&1 || { tail -40 /tmp/composer.log; exit 1; }
grep -E "cms-site-blocks|keepsuit" /tmp/composer.log
php /wt/cms-site-blocks/tests/stand/composer-check.php $P
