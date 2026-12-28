#!/usr/bin/env bash
# Сколько места осталось базе стенда. База в памяти, сайты прежних прогонов в ней остаются, и без места испытания падают с посторонними ошибками.
#   bash tests/stand/space.sh <сколько МБ нужно>
S="${SX_STAND:-sxblk}"
FREE="$(MSYS_NO_PATHCONV=1 docker exec "$S-db" df -Pm /var/lib/mysql 2>/dev/null | awk 'NR == 2 { print $4 }')"
if [ -z "$FREE" ]; then echo "НЕТ БАЗЫ: контейнер $S-db не отвечает" >&2; exit 1; fi
if [ "$FREE" -lt "$1" ]; then
    echo "НЕТ МЕСТА: у базы $S-db свободно $FREE МБ, нужно $1. Поднимите её заново: bash tests/stand/up.sh fresh (примеры сайтов собираются ещё раз)" >&2
    exit 1
fi
echo "место у базы $S-db: свободно $FREE МБ"
