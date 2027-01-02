#!/bin/sh
# Внутри контейнера стенда: наборы рядом, поломки и замеры — после них, чтобы не мешать друг другу.
cd /app/new/vendor/skeeks/cms-site-blocks || exit 1
code=0
# refs — здесь: подпись справочника считает всю таблицу брендов, а во второй волне бренды добавляют cards, rcards, product и bfields.
for s in show attack links current fragments cache load processes api sets assets crop core edges sections ssets admin search record same places area meta refs; do timeout 90 php tests/stand/run.php $s > /tmp/r_$s 2>&1 & eval p_$s=$!; done
timeout 60 php tests/stand/migration.php > /tmp/r_migration 2>&1 & p_migration=$!
for s in show attack links current fragments cache load processes api sets assets crop core edges sections ssets admin search record same places area meta refs migration; do eval wait \$p_$s || code=1; done
# Второй волной: рядом со всеми сразу соседи мешают друг другу — общая папка стилей, замки базы.
timeout 110 php tests/stand/run.php logos > /tmp/r_logos 2>&1 & p_logos=$!
timeout 110 php tests/stand/run.php form > /tmp/r_form 2>&1 & p_form=$!
timeout 110 php tests/stand/run.php lists > /tmp/r_lists 2>&1 & p_lists=$!
timeout 110 php tests/stand/run.php signed > /tmp/r_signed 2>&1 & p_signed=$!
timeout 110 php tests/stand/run.php time > /tmp/r_time 2>&1 & p_time=$!
timeout 110 php tests/stand/run.php kept > /tmp/r_kept 2>&1 & p_kept=$!
timeout 110 php tests/stand/run.php product > /tmp/r_product 2>&1 & p_product=$!
timeout 110 php tests/stand/run.php hparts > /tmp/r_hparts 2>&1 & p_hparts=$!
timeout 110 php tests/stand/run.php bfields > /tmp/r_bfields 2>&1 & p_bfields=$!
timeout 110 php tests/stand/run.php cards > /tmp/r_cards 2>&1 & p_cards=$!
timeout 110 php tests/stand/run.php rcards > /tmp/r_rcards 2>&1 & p_rcards=$!
timeout 110 php tests/stand/run.php opages > /tmp/r_opages 2>&1 & p_opages=$!
timeout 110 php tests/stand/run.php more > /tmp/r_more 2>&1 & p_more=$!
timeout 110 php tests/stand/run.php rights > /tmp/r_rights 2>&1 & p_rights=$!
timeout 110 php tests/stand/run.php labels > /tmp/r_labels 2>&1 & p_labels=$!
timeout 110 php tests/stand/run.php ready > /tmp/r_ready 2>&1 & p_ready=$!
timeout 110 php tests/stand/run.php inserts > /tmp/r_inserts 2>&1 & p_inserts=$!
timeout 110 php tests/stand/run.php ownfields > /tmp/r_ownfields 2>&1 & p_ownfields=$!
timeout 110 php tests/stand/run.php sarea > /tmp/r_sarea 2>&1 || code=1
wait $p_logos || code=1; wait $p_form || code=1; wait $p_lists || code=1; wait $p_kept || code=1; wait $p_product || code=1; wait $p_signed || code=1; wait $p_time || code=1; wait $p_hparts || code=1; wait $p_bfields || code=1; wait $p_cards || code=1; wait $p_rcards || code=1; wait $p_opages || code=1; wait $p_more || code=1; wait $p_rights || code=1; wait $p_labels || code=1; wait $p_ready || code=1; wait $p_inserts || code=1; wait $p_ownfields || code=1
# Гонки — отдельно: им нужны свободные процессоры, иначе одновременности не выйдет.
timeout 60 php tests/stand/run.php race > /tmp/r_race 2>&1 || code=1
timeout 60 php tests/stand/run.php srace > /tmp/r_srace 2>&1 || code=1
timeout 60 php tests/stand/run.php prace > /tmp/r_prace 2>&1 || code=1
timeout 200 sh tests/stand/neighbors.sh > /tmp/r_neighbors 2>&1 & p_neighbors=$!
timeout 240 sh tests/stand/composer.sh > /tmp/r_composer 2>&1 || code=1
wait $p_neighbors || code=1
timeout 60 php tests/stand/pages.php > /tmp/r_pages 2>&1 || code=1
timeout 110 php tests/stand/records.php > /tmp/r_records 2>&1 || code=1
timeout 150 php tests/stand/rest.php > /tmp/r_rest 2>&1 || code=1
timeout 100 php tests/stand/srest.php > /tmp/r_srest 2>&1 || code=1
timeout 100 php tests/stand/arest.php > /tmp/r_arest 2>&1 || code=1
timeout 100 php tests/stand/prest.php > /tmp/r_prest 2>&1 || code=1
timeout 110 php tests/stand/whole.php > /tmp/r_whole 2>&1 || code=1
timeout 110 php tests/stand/areas.php > /tmp/r_areas 2>&1 || code=1
timeout 110 php tests/stand/visitor.php > /tmp/r_visitor 2>&1 || code=1
timeout 110 php tests/stand/forms.php > /tmp/r_forms 2>&1 || code=1
timeout 110 php tests/stand/dealers.php > /tmp/r_dealers 2>&1 || code=1
timeout 110 php tests/stand/product-rest.php > /tmp/r_product_rest 2>&1 || code=1
timeout 60 php tests/stand/bench-list.php > /tmp/r_bench_list 2>&1 || code=1
timeout 60 php tests/stand/bench.php > /tmp/r_bench 2>&1 || code=1
timeout 60 php tests/stand/bench-record.php > /tmp/r_bench_record 2>&1 || code=1
timeout 60 php tests/stand/bench-area.php > /tmp/r_bench_area 2>&1 || code=1
# Рядом сейчас никто не идёт: сайты прошедших испытаний больше не нужны, а место в базе — нужно.
timeout 300 php tests/stand/clean.php > /tmp/r_clean 2>&1 || code=1
timeout 200 env SX_JOBS=6 php tests/stand/mutate.php > /tmp/r_mutate 2>&1 & p_mutate=$!
timeout 200 env SX_JOBS=6 php tests/stand/mutate.php sets > /tmp/r_mutate_sets 2>&1 & p_mutate_sets=$!
wait $p_mutate || code=1; wait $p_mutate_sets || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php sections > /tmp/r_mutate_sections 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php record > /tmp/r_mutate_record 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php admin > /tmp/r_mutate_admin 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php area > /tmp/r_mutate_area 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php sarea > /tmp/r_mutate_sarea 2>&1 || code=1
timeout 300 php tests/stand/clean.php >> /tmp/r_clean 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php form > /tmp/r_mutate_form 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php list > /tmp/r_mutate_list 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php kept > /tmp/r_mutate_kept 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php data > /tmp/r_mutate_data 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php meta > /tmp/r_mutate_meta 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php product > /tmp/r_mutate_product 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php buttons > /tmp/r_mutate_buttons 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php signed > /tmp/r_mutate_signed 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php time > /tmp/r_mutate_time 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php refs > /tmp/r_mutate_refs 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php hparts > /tmp/r_mutate_hparts 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php bfields > /tmp/r_mutate_bfields 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php cards > /tmp/r_mutate_cards 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php rcards > /tmp/r_mutate_rcards 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php opages > /tmp/r_mutate_opages 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php more > /tmp/r_mutate_more 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php rights > /tmp/r_mutate_rights 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php labels > /tmp/r_mutate_labels 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php ready > /tmp/r_mutate_ready 2>&1 || code=1
timeout 200 env SX_JOBS=10 php tests/stand/mutate.php inserts > /tmp/r_mutate_inserts 2>&1 || code=1
timeout 200 env SX_JOBS=1 php tests/stand/mutate.php race > /tmp/r_mutate_race 2>&1 || code=1
timeout 400 php tests/stand/mutate-preview.php > /tmp/r_mutate_preview 2>&1 || code=1
timeout 300 php tests/stand/clean.php >> /tmp/r_clean 2>&1 || code=1
for s in show attack links current fragments cache load processes api sets race assets crop core edges sections ssets admin search record same places area meta form lists logos sarea kept signed time product refs hparts bfields cards rcards srace prace opages more rights labels ready inserts ownfields migration neighbors composer pages records rest srest arest prest areas visitor whole forms dealers product_rest bench bench_list bench_record bench_area mutate mutate_sets mutate_record mutate_sections mutate_admin mutate_area mutate_sarea mutate_form mutate_list mutate_kept mutate_data mutate_meta mutate_product mutate_buttons mutate_signed mutate_time mutate_refs mutate_hparts mutate_bfields mutate_cards mutate_rcards mutate_opages mutate_more mutate_rights mutate_labels mutate_ready mutate_inserts mutate_race mutate_preview clean; do echo "=== $s"; cat /tmp/r_$s; done
exit $code
