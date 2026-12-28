#!/usr/bin/env bash
# Весь набор одной командой:
#   bash tests/run.sh            движок, разбор HTML, поломки, стенд, замеры (от двух до трёх минут)
#   bash tests/run.sh offline    без стенда: база и сайт не нужны, 15 секунд
cd "$(dirname "$0")/.." || exit 1
export MSYS_NO_PATHCONV=1
P="$(pwd -W 2>/dev/null || pwd)"
[ -f tests/vendor/autoload.php ] || { echo "Нет движка: docker run --rm -v \"$P:/w\" -w /w/tests composer:2 composer install"; exit 1; }
LOG=tests/var; mkdir -p $LOG; CODE=0
docker run --rm --name "${SX_STAND:-sxblk}-offline-$$" --network none -m 2g --cpus 8 -v "$P:/w:ro" skeeks-com-local-php sh -c '
    mkdir /tmp/w; cd /w; cp -r src tests /tmp/w; cd /tmp/w; code=0
    for s in safety checker limits cases html executable sections parts; do SX_SUITE=$s timeout 60 php -d memory_limit=128M tests/engine/run.php > /tmp/$s 2>&1 & eval p_$s=$!; done
    timeout 110 php tests/engine/mutate.php > /tmp/mutate 2>&1 & p_mutate=$!
    for s in safety checker limits cases html executable sections parts mutate; do eval wait \$p_$s || code=1; echo "=== $s"; cat /tmp/$s; done; exit $code' > $LOG/offline.log 2>&1 &
OFF=$!
if [ "$1" != offline ]; then
    rm -f $LOG/stand.log
    # Место — до прогона и после: если оно кончилось на середине, неверны и отказы, и «замеченные» поломки.
    if bash tests/stand/up.sh > $LOG/up.log 2>&1 && bash tests/stand/space.sh "${SX_SPACE:-350}" >> $LOG/up.log 2>&1; then
        docker exec "${SX_STAND:-sxblk}-php" sh /app/new/vendor/skeeks/cms-site-blocks/tests/stand/all.sh > $LOG/stand.log 2>&1 || CODE=1
        bash tests/stand/space.sh 40 || { CODE=1; echo "МЕСТО КОНЧИЛОСЬ ВО ВРЕМЯ ПРОГОНА: итогам стенда верить нельзя"; }
    else
        CODE=1; tail -5 $LOG/up.log
    fi
    [ $CODE = 0 ] && echo "OK    стенд" || echo "СБОЙ  стенд"
    grep -hE '^(===|---|FAIL|(PHP )?Fatal|ПРОПУЩЕНО|НЕТ МЕСТА|пройдено|поломок|  \||страниц)' $LOG/stand.log 2>/dev/null
fi
wait $OFF && echo "OK    движок" || { echo "СБОЙ  движок"; CODE=1; }
grep -hE '^(===|FAIL|(PHP )?Fatal|ПРОПУЩЕНО|НЕТ МЕСТА|пройдено|поломок)' $LOG/offline.log
[ $CODE = 0 ] && echo "ИТОГ: прошло всё" || echo "ИТОГ: есть сбои, подробности в $LOG/*.log"
exit $CODE
