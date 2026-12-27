#!/bin/sh
# Внутри контейнера стенда: наборы рядом, поломки и замеры — после них, чтобы не мешать друг другу.
cd /app/new/vendor/skeeks/cms-site-blocks || exit 1
code=0
for s in show attack links current fragments cache load processes; do timeout 60 php tests/stand/run.php $s > /tmp/r_$s 2>&1 & eval p_$s=$!; done
timeout 60 php tests/stand/migration.php > /tmp/r_migration 2>&1 & p_migration=$!
for s in show attack links current fragments cache load processes migration; do eval wait \$p_$s || code=1; done
timeout 100 sh tests/stand/composer.sh > /tmp/r_composer 2>&1 || code=1
timeout 60 php tests/stand/pages.php > /tmp/r_pages 2>&1 || code=1
timeout 60 php tests/stand/bench.php > /tmp/r_bench 2>&1 || code=1
timeout 200 php tests/stand/mutate.php > /tmp/r_mutate 2>&1 || code=1
for s in show attack links current fragments cache load processes migration composer pages bench mutate; do echo "=== $s"; cat /tmp/r_$s; done
exit $code
