<?php
/**
 * Страница-пример из настоящих секций и вход в админку стенда — посмотреть экран глазами. Полный набор её не создаёт и не трогает.
 *   docker exec sxsct-php php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/example.php 8134
 * Печатает адреса. Входят по ключу из адреса: пароля у сотрудников стенда нет, порт открыт только этому компьютеру.
 */
require __DIR__.'/boot.php';
require __DIR__.'/key.php';
use skeeks\cms\models\{CmsSite, CmsUser};
use skeeks\siteblocks\models\CmsSiteView;
use skeeks\siteblocks\section\PageState;

$db = Yii::$app->db;
$port = (int) ($argv[1] ?? 8134);
Fixture::$site = $site = CmsSite::findOne(6);
Fixture::enter($site);
$db->createCommand()->delete('{{%cms_tree}}', ['and', ['cms_site_id' => 6], ['like', 'code', 'primer%', false]])->execute();
$db->createCommand()->delete('{{%cms_site_change_set}}', ['and', ['cms_site_id' => 6], ['like', 'name', 'Весеннее обновление%', false]])->execute();
$db->createCommand("UPDATE {{%cms_site_view}} SET current_version_id=NULL WHERE cms_site_id=6 AND code LIKE 'primer-%'")->execute();
$db->createCommand()->delete('{{%cms_site_view}}', ['and', ['cms_site_id' => 6], ['like', 'code', 'primer-%', false]])->execute();

// Виды содержимого, оставшиеся от испытаний: в меню админки они мешают смотреть.
$db->createCommand()->update('{{%cms_content}}', ['is_visible' => 0], ['name' => 'Новости испытаний'])->execute();

// Сотрудники: администратор и редактор разделов без права на скрипты.
$boris = editor('Борис');
$anna = person('Анна');
// Хеш случайной строки: без него админка потребует задать пароль, а войти по нему нельзя.
$db->createCommand()->update('{{%cms_user}}', ['password_hash' => password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)], ['id' => [$anna->id, $boris->id]])->execute();
foreach ([$anna, $boris] as $person) {
    $db->createCommand()->insert('{{%cms_user_email}}', ['cms_site_id' => 6, 'cms_user_id' => $person->id, 'value' => "stand{$person->id}@example.test", 'sort' => 1])->execute();
}
$keys = ['admin-'.bin2hex(random_bytes(6)) => (int) $anna->id, 'editor-'.bin2hex(random_bytes(6)) => (int) $boris->id];
file_put_contents(ROOT_DIR.'/login.json', json_encode($keys));
copy(__DIR__.'/login.php', ROOT_DIR.'/login.php');
touch(ROOT_DIR.'/file-session');

$root = $site->rootCmsTree;
$type = (int) $db->createCommand('SELECT id FROM {{%cms_tree_type}} WHERE code="text" ORDER BY id LIMIT 1')->queryScalar() ?: (int) $db->createCommand('SELECT MIN(id) FROM {{%cms_tree_type}}')->queryScalar();
$page = function (string $code, string $name, string $text = '') use ($db, $root, $type): int {
    $db->createCommand()->insert('{{%cms_tree}}', ['cms_site_id' => 6, 'pid' => $root->id, 'level' => 1, 'code' => $code, 'dir' => $code, 'name' => $name, 'seo_h1' => '', 'active' => 'Y', 'priority' => 9999, 'view_file' => PageState::VIEW, 'tree_type_id' => $type, 'description_full' => $text])->execute();
    $id = (int) $db->lastInsertID;
    $db->createCommand()->update('{{%cms_tree}}', ['pids' => "{$root->id}/$id"], ['id' => $id])->execute();

    return $id;
};
$content = $db->createCommand("SELECT c.code FROM {{%cms_content}} c JOIN {{%cms_content_element}} e ON e.content_id=c.id WHERE e.cms_site_id=6 AND e.active='Y' AND e.image_id IS NOT NULL GROUP BY c.id ORDER BY COUNT(*) DESC LIMIT 1")->queryScalar();
$view = function (string $code, string $source, array $parts): void {
    call('cms_view_draft_save', ['code' => $code, 'source' => $source, 'parts' => $parts]);
    call('cms_view_publish', ['code' => $code, 'version' => 1, 'current_version' => 0]);
};
$view('primer-articles', 'content', ['wrapper' => '<div class="ex-cards">{{ items }}</div>', 'item' => '<a class="ex-card" href="{{ item.url }}"><b>{{ item.name }}</b><span>{{ item.intro | strip_html | truncate: 110 }}</span></a>']);
$view('primer-contacts', 'contacts', ['item' => '<address class="ex-contacts">{% for phone in item.phones %}<a href="{{ phone.url }}">{{ phone.value }}</a>{% endfor %}{% for email in item.emails %}<a href="{{ email.url }}">{{ email.value }}</a>{% endfor %}</address>']);

$id = $page('primer', 'Ремонт квартир под ключ', '<main><h1>Ремонт квартир</h1><p>Прежний текст страницы: он остался в редактировании раздела.</p></main>');
$base = '.ex{max-width:1080px;margin:0 auto;padding:56px 24px;box-sizing:border-box}.ex h2{margin:0 0 20px;font-size:30px;line-height:1.2}.ex p{line-height:1.6}';
$sections = [
    ['hero', 'Первый экран', '<section class="ex-hero"><div class="ex"><h1>Ремонт квартир под ключ</h1><p>Считаем смету за один день, работаем по договору и сдаём в срок.</p><a class="ex-button" href="#price">Посмотреть цены</a></div></section>', $base.'.ex-hero{background:#16324f;color:#fff}.ex-hero h1{margin:0 0 12px;font-size:44px;line-height:1.1;color:#fff}.ex-button{display:inline-block;margin-top:12px;padding:13px 24px;border-radius:8px;background:#ffc857;color:#16324f;font-weight:600}', ['question' => 'Чем вы занимаетесь?']],
    ['steps', 'Как мы работаем', '<section><div class="ex"><h2>Как мы работаем</h2><ol class="ex-steps"><li><b>Замер</b> Приезжаем в удобный день, это бесплатно.</li><li><b>Смета</b> Фиксируем цену и сроки в договоре.</li><li><b>Работа</b> Каждую неделю присылаем фотоотчёт.</li><li><b>Сдача</b> Вы принимаете работу по списку.</li></ol></div></section>', '.ex-steps{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:16px;margin:0;padding:0;list-style:none}.ex-steps li{padding:20px;border:1px solid #d9e2ec;border-radius:12px}.ex-steps b{display:block;margin-bottom:6px;font-size:18px}', ['question' => 'Как всё будет проходить?']],
    ['price', 'Цены', '<section><div class="ex"><h2>Цены</h2><table class="ex-price"><thead><tr><th>Вид ремонта</th><th>За м²</th><th>Срок для 50 м²</th></tr></thead><tbody><tr><td>Косметический</td><td>от 6 500 ₽</td><td>3 недели</td></tr><tr><td>Капитальный</td><td>от 14 000 ₽</td><td>2 месяца</td></tr><tr><td>Под ключ с проектом</td><td>от 21 000 ₽</td><td>3 месяца</td></tr></tbody></table></div></section>', '.ex-price{width:100%;border-collapse:collapse}.ex-price th,.ex-price td{padding:14px 12px;border-bottom:1px solid #d9e2ec;text-align:left}', ['question' => 'Сколько это стоит?']],
    ['calc', 'Калькулятор стоимости', '<section><div class="ex"><h2>Посчитайте примерно</h2><p><label>Площадь, м² <input type="number" min="10" max="300" value="50" data-ex-area></label> — <b data-ex-sum>от 325 000 ₽</b></p></div></section>', '', ['js' => "document.querySelectorAll('[data-part=\"calc\"]').forEach(function (part) {\n    var area = part.querySelector('[data-ex-area]'), sum = part.querySelector('[data-ex-sum]');\n    area.addEventListener('input', function () { sum.textContent = 'от ' + (area.value * 6500).toLocaleString('ru-RU') + ' ₽'; });\n});"]],
    ['spring', 'Весенняя скидка на кухни и ванные комнаты: очень длинное название, которое редактор не стал сокращать, потому что так понятнее отделу продаж', '<section><div class="ex"><h2>До конца марта ванная — со скидкой 10%</h2><p>Скидка действует на работы, материалы считаем по чекам.</p></div></section>', '', ['from' => '2027-03-01', 'until' => '2027-04-01']],
    ['articles', 'Полезные статьи', '<section><div class="ex"><h2>Полезное</h2>'.block("type=\"content\" content=\"$content\" view=\"primer-articles\" limit=\"3\"", '<p>Статьи скоро появятся.</p>').'</div></section>', '.ex-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px}.ex-card{display:block;padding:20px;border-radius:12px;background:#f2f5f8;color:inherit}.ex-card b{display:block;margin-bottom:8px}', []],
    ['faq', 'Вопросы и ответы', '<section><div class="ex"><h2>Частые вопросы</h2><details><summary>Можно ли жить в квартире во время ремонта?</summary><p>Да, если делаем по комнатам. Срок тогда вырастет примерно на треть.</p></details><details><summary>Кто закупает материалы?</summary><p>Можем мы, можете вы. Чеки отдаём в любом случае.</p></details></div></section>', '', ['question' => 'Что ещё нужно знать заранее?']],
    ['newyear', 'Новогодняя акция', '<section><div class="ex"><h2>Дизайн-проект в подарок</h2></div></section>', '', ['from' => '2025-12-01', 'until' => '2026-01-10']],
    ['reviews', 'Отзывы', '<section><div class="ex"><h2>Отзывы</h2><p>Раздел готовится.</p></div></section>', '', ['is_shown' => false]],
    ['contacts', 'Контакты', '<section class="ex-end"><div class="ex"><h2>Позвоните или напишите</h2>'.block('type="contacts" view="primer-contacts"', '<p>Телефон появится позже.</p>').'</div></section>', '.ex-end{background:#f2f5f8}.ex-contacts{display:flex;flex-wrap:wrap;gap:20px;font-style:normal;font-size:20px}', ['question' => 'Как с вами связаться?']],
];
foreach ($sections as [$code, $name, $html, $css, $more]) {
    call('cms_section_save', $more + ['tree_id' => $id, 'code' => $code, 'name' => $name, 'html' => $html, 'css' => $css], scripter('Помощник сайта'));
}
// История: правки двух сотрудников и программы; и набор, который ещё готовится.
Yii::$app->user->setIdentity($boris);
$store = fn () => Fixture::page()->sections();
$edit = function (string $code, array $fields, string $note = '') use ($store, $id): void {
    $section = $store()->byCode($id, $code);
    $store()->publish($id, $code, $fields, skeeks\siteblocks\section\SectionStore::revision($section->currentVersion), null, $note, skeeks\siteblocks\changes\Access::full());
};
$price = $store()->byCode($id, 'price')->currentVersion->html;
$edit('price', ['html' => $price = str_replace('6 500', '6 900', $price)], 'Новые цены с января');
Yii::$app->user->setIdentity($anna);
$edit('price', ['html' => str_replace('3 недели', '25 дней', $price), 'name' => 'Цены на ремонт']);
$set = call('cms_change_set_save', ['name' => 'Весеннее обновление'], scripter('Помощник сайта'))['change_set']['id'];
call('cms_section_save', ['tree_id' => $id, 'code' => 'hero', 'revision' => call('cms_section_get', ['tree_id' => $id, 'code' => 'hero'])['revision'], 'html' => '<section class="ex-hero"><div class="ex"><h1>Весенний ремонт</h1></div></section>', 'change_set_id' => $set], scripter('Помощник сайта'));

$empty = $page('primer-pusto', 'Новая страница без секций');
$many = $page('primer-50', 'Страница из 50 секций');
for ($i = 1; $i <= 50; $i++) {
    call('cms_section_save', ['tree_id' => $many, 'code' => "part-$i", 'name' => "Секция номер $i", 'html' => "<section><div class=\"ex\"><h2>Секция $i</h2></div></section>", 'is_shown' => $i % 7 !== 0]);
}
exec('rm -rf '.ROOT_DIR.'/frontend/runtime/cache');
$host = "http://127.0.0.1:$port";
echo "Страница: $host/primer\n";
foreach ($keys as $key => $_) {
    $who = str_starts_with($key, 'admin') ? 'администратор' : 'редактор без права на скрипты';
    echo "Вход, $who:\n";
    foreach (['секции' => $id, 'пустая страница' => $empty, '50 секций' => $many] as $name => $tree) {
        echo "  $name: $host/?stand-login=$key&go=".rawurlencode("/~sxx/cms/admin-tree/sections?pk=$tree")."\n";
    }
}
