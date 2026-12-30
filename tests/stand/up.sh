#!/usr/bin/env bash
# Поднимает одноразовый стенд: база в памяти, код сайта — копия внутри контейнера, пакеты — из рабочих папок.
#   bash tests/stand/up.sh          поднять или обновить код (база остаётся)
#   bash tests/stand/up.sh fresh    ещё и база заново
#   bash tests/stand/up.sh down     убрать всё своё
# Берёт готовые образы и данные локального стенда skeeks.com (только чтение), сам стенд не трогает.
#   http://localhost:8094 — новые ядро и тема, пакет подключён
#   http://localhost:8095 — новые ядро и тема без пакета
#   http://localhost:8096 — ядро и тема до изменений (BASE_CMS, BASE_THEME)
# Второй стенд рядом: SX_STAND=имя SX_PORT=8104 — контейнеры имя-php и имя-db, порты 8104–8106.
cd "$(dirname "$0")/../.." || exit 1
export MSYS_NO_PATHCONV=1
P="$(pwd -W 2>/dev/null || pwd)"; W="$(dirname "$P")"
CMS="${SX_CMS:-$W/cms-site-data}"; THEME="${SX_THEME:-$W/cms-theme-unify-v2-site-data}"
MCP="${SX_MCP:-$W/cms-mcp-site-data}"; FORM="${SX_FORM:-$W/cms-module-form2-site-forms}"
SEARCH="${SX_SEARCH:-$W/cms-search-sections}"
SHOP="${SX_SHOP:-$W/cms-shop-product-blocks}"; SHOP_THEME="${SX_SHOP_THEME:-$W/theme-unify-shop-product-card}"
BASE_CMS="${BASE_CMS:-6.4.9.113}"; BASE_THEME="${BASE_THEME:-2.2.2.13}"; BASE_MCP="${BASE_MCP:-1.0.36}"; BASE_SEARCH="${BASE_SEARCH:-3.0.1.16}"; BASE_FORM="${BASE_FORM:-3.0.2.18}"; BASE_SHOP="${BASE_SHOP:-3.2.7.59}"; BASE_SHOP_THEME="${BASE_SHOP_THEME:-2.2.1.36}"
S="${SX_STAND:-sxblk}"; PORT="${SX_PORT:-8094}"
# Откуда данные: локальный стенд или своя копия его базы (SX_SITEDB), если он остановлен.
SITEDB="${SX_SITEDB:-skeeks-com-local-db-1}"
if [ "$1" = down ]; then docker rm -f $S-php $S-db 2>/dev/null; docker network rm $S-net 2>/dev/null; exit 0; fi
docker network inspect $S-net >/dev/null 2>&1 || docker network create $S-net >/dev/null
[ "$1" = fresh ] && docker rm -f $S-db $S-php >/dev/null 2>&1
if ! docker inspect $S-db >/dev/null 2>&1; then
    docker run -d --name $S-db --network $S-net --network-alias db --tmpfs "/var/lib/mysql:size=${SX_DB_SIZE:-900m}" \
        -e MARIADB_ROOT_PASSWORD=root -e MARIADB_DATABASE=skeeks_local -e MARIADB_USER=skeeks -e MARIADB_PASSWORD=skeeks mariadb:10.5 \
        --skip-log-bin --performance-schema=OFF --innodb-log-file-size=32M --innodb-buffer-pool-size=128M --innodb-flush-log-at-trx-commit=0 \
        --innodb-compression-default=OFF --character-set-server=utf8mb4 >/dev/null || exit 1
    until docker exec $S-db mysql -uskeeks -pskeeks skeeks_local -e 'select 1' >/dev/null 2>&1; do sleep 1; done
    # Структура — всей базы, строки — только у таблиц сайта: без журналов, клиентов и переписки.
    docker exec $SITEDB sh -c 'P="-uroot -p$MYSQL_ROOT_PASSWORD$MARIADB_ROOT_PASSWORD"; mysqldump $P --no-data --skip-comments skeeks_local
        D=$(mysql $P -N -e "select table_name from information_schema.tables where table_schema=\"skeeks_local\" and (table_name in (\"migration\",\"auth_item\",\"auth_item_child\",\"auth_rule\",\"cms_site\",\"cms_site_domain\",\"cms_site_address\",\"cms_site_phone\",\"cms_site_email\",\"cms_site_social\",\"cms_lang\",\"cms_theme\",\"cms_component_settings\",\"cms_storage_file\",\"cms_country\",\"cms_measure\",\"cms_saved_filter\",\"money_currency\",\"cms_faq\",\"cms_faq2tree\") or table_name like \"cms_tree%\" or table_name like \"cms_content%\" or table_name like \"shop_site%\" or table_name like \"shop_type_price%\" or table_name = \"shop_store\" or table_name like \"shop_product%\" or table_name in (\"form2_form\",\"form2_form_property\"))")
        mysqldump $P --no-create-info --skip-comments --single-transaction skeeks_local $D' 2>/dev/null \
        | sed "s/\`PAGE_COMPRESSED\`='ON'//" | (echo "SET FOREIGN_KEY_CHECKS=0;"; cat) | docker exec -i $S-db mysql -uroot -proot skeeks_local || exit 1
    # Сотрудников на стенде нет, а ссылки на них в строках остались: сохранить такую запись не дал бы внешний ключ.
    docker exec $S-db mysql -uroot -proot -N information_schema -e "SELECT CONCAT('UPDATE \`', TABLE_NAME, '\` SET \`', COLUMN_NAME, '\`=NULL WHERE \`', COLUMN_NAME, '\` IS NOT NULL;') FROM KEY_COLUMN_USAGE JOIN COLUMNS USING (TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME)
        WHERE TABLE_SCHEMA='skeeks_local' AND REFERENCED_TABLE_NAME='cms_user' AND IS_NULLABLE='YES'" | (echo 'SET FOREIGN_KEY_CHECKS=0;'; cat) | docker exec -i $S-db mysql -uroot -proot skeeks_local || exit 1
    # Штатная тема вместо своей темы skeeks.com, ключей и паролей в настройках нет.
    docker exec $S-db mysql -uroot -proot skeeks_local -e "GRANT ALL ON *.* TO 'skeeks'@'%';
        UPDATE cms_theme SET is_active=NULL WHERE cms_site_id IN (1,6); UPDATE cms_theme SET is_active=1 WHERE cms_site_id IN (1,6) AND code='unify';
        UPDATE cms_site_domain SET is_main=NULL;
        DELETE FROM cms_component_settings WHERE component NOT LIKE '%cmsWidgets%' AND component NOT LIKE '%components%Seo%' AND component NOT LIKE '%components%Cms'"
fi
if ! docker inspect $S-php >/dev/null 2>&1; then
    docker run -d --name $S-php --network $S-net -p 127.0.0.1:$PORT:8094 -p 127.0.0.1:$((PORT + 1)):8095 -p 127.0.0.1:$((PORT + 2)):8096 --tmpfs /app/state:size=300m \
        -v skeeks-com-local_app-fast-data:/ro/app:ro -v skeeks-com-local_vendor-data:/ro/vendor:ro -v skeeks-com-local_shared-vendor-fast-data:/ro/shared:ro \
        -v "$P:/wt/cms-site-blocks:ro" -v "$CMS:/wt/cms:ro" -v "$THEME:/wt/cms-theme-unify-v2:ro" -v "$MCP:/wt/cms-mcp:ro" -v "$SEARCH:/wt/cms-search:ro" -v "$FORM:/wt/cms-module-form2:ro" -v "$SHOP:/wt/cms-shop:ro" -v "$SHOP_THEME:/wt/theme-unify-shop:ro" \
        -e ENV=dev -w /app skeeks-com-local-php sleep infinity >/dev/null || exit 1
fi
for x in "$CMS $BASE_CMS cms" "$THEME $BASE_THEME cms-theme-unify-v2" "$MCP $BASE_MCP cms-mcp" "$SEARCH $BASE_SEARCH cms-search" "$FORM $BASE_FORM cms-module-form2" "$SHOP $BASE_SHOP cms-shop" "$SHOP_THEME $BASE_SHOP_THEME theme-unify-shop"; do set -- $x
    git -C "$1" archive "$2" | docker exec -i $S-php sh -c "rm -rf /base/$3; mkdir -p /base/$3; tar x -C /base/$3" || exit 1
done
# Composer для проверки настоящей установки: берётся из образа, сеть ему не нужна.
docker exec $S-php test -s /tmp/composer.phar || docker run --rm --network none --entrypoint cat composer:2 /usr/bin/composer | docker exec -i $S-php sh -c 'cat > /tmp/composer.phar'
docker exec $S-php sh /wt/cms-site-blocks/tests/stand/build.sh
