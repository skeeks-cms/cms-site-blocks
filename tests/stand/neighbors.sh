#!/bin/sh
# Внутри контейнера стенда: прежние наборы ядра и cms-mcp на том же сайте, вместе с пакетом блоков.
cp -r /wt/cms/tests /app/new/vendor/skeeks/cms/ && cp -r /wt/cms-mcp/tests /app/new/vendor/skeeks/cms-mcp/
cd /app/new/vendor/skeeks || exit 1
export TEST_APP_ROOT=/app/new ENV=dev
# Наборам нужны сотрудники: на стенде своих нет, испытания пакета заводят их сами.
TEST_ADMIN_ID=$(php -r '
    $db = new PDO("mysql:host=db;dbname=skeeks_local", "root", "root", [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    foreach ([["Прежние", "root"], ["Второй", "root"], ["Обычный", null]] as [$name, $role]) {
        $id = $db->query("SELECT id FROM cms_user WHERE last_name=".$db->quote("Соседей")." AND first_name=".$db->quote($name))->fetchColumn();
        if (!$id) {
            $db->prepare("INSERT INTO cms_user (auth_key, cms_site_id, first_name, last_name, is_active) VALUES (?, 6, ?, ?, 1)")->execute([bin2hex(random_bytes(16)), $name, "Соседей"]);
            $id = $db->lastInsertId();
            $role && $db->prepare("INSERT INTO auth_assignment (item_name, cms_user_id) VALUES (?, ?)")->execute([$role, $id]);
        }
        $admin ??= $id;
    }
    echo $admin;')
export TEST_ADMIN_ID
code=0
run() { name=$1; shift; timeout 60 env "$@" > /tmp/n_$name 2>&1; result=$?; echo "--- $name: $(tail -1 /tmp/n_$name | cut -c1-200)"; [ $result = 0 ] || { echo "FAIL  neighbors.$name: код $result"; head -3 /tmp/n_$name | cut -c1-400; code=1; }; }
run text-patch php cms/tests/text-patch.php
run image-preview-filter-class php cms/tests/image-preview-filter-class.php /app/new/vendor /app/new/vendor/skeeks/cms/src/controllers/ImagePreviewController.php
run meta-text php cms/tests/meta-text.php
run site-revisions SITE_REVISIONS_TEST=local php cms/tests/site-revisions-stand.php
run site-revisions-race SITE_REVISIONS_RACE_TEST=disposable php cms/tests/site-revisions-race.php
run site-revision-migration SITE_REVISION_MIGRATION_TEST=local php cms/tests/site-revision-migration-db.php
run change-set-argument CHANGE_SET_TEST=local php cms-mcp/tests/change-set-argument.php
run html-patch HTML_PATCH_TEST=local php cms-mcp/tests/html-patch.php
run content-create CONTENT_CREATE_TEST=local php cms-mcp/tests/content-create.php
[ ! -f cms-mcp/tests/required-properties.php ] || run required-properties REQUIRED_PROPERTIES_TEST=local php cms-mcp/tests/required-properties.php
run theme-activate THEME_ACTIVATE_TEST=local php cms-mcp/tests/theme-activate.php
run page-templates PAGE_TEMPLATES_TEST=local php cms-mcp/tests/page-templates.php
run content-properties CONTENT_PROPERTIES_TEST=local php cms-mcp/tests/content-properties.php
run tree-properties TREE_PROPERTIES_TEST=local php cms-mcp/tests/tree-properties.php
run list-pages LIST_PAGES_TEST=local php cms-mcp/tests/list-pages.php
run site-contacts SITE_CONTACTS_TEST=local php cms-mcp/tests/site-contacts.php
run site-contacts-migration SITE_CONTACTS_MIGRATION_TEST=local php cms/tests/site-contacts-visibility-migration-db.php
exit $code
