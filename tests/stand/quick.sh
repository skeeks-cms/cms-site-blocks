#!/usr/bin/env bash
# Для работы над пакетом: переносит код в поднятый стенд и запускает названные наборы рядом. Не заменяет tests/run.sh.
#   SX_STAND=имя bash tests/stand/quick.sh api sets
cd "$(dirname "$0")/../.." || exit 1
export MSYS_NO_PATHCONV=1
C="${SX_STAND:-sxblk}-php"
docker exec "$C" sh -c 'for p in cms-site-blocks cms cms-mcp cms-search cms-theme-unify-v2 cms-module-form2 cms-shop; do (cd /wt/$p && tar c src $([ $p = cms-site-blocks ] && echo tests/stand tests/engine examples)) | tar x -C /app/new/vendor/skeeks/$p; done; rm -rf /app/new/frontend/runtime/cache
    cd /app/new/vendor/skeeks/cms-site-blocks; code=0
    for s in '"$*"'; do timeout 110 php tests/stand/run.php $s > /tmp/q_$s 2>&1 & eval p_$s=$!; done
    for s in '"$*"'; do eval wait \$p_$s || code=1; echo "=== $s"; grep -vE "^> |^  [0-9.]+ с" /tmp/q_$s; done; exit $code'
