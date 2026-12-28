<?php
/**
 * Два типовых клиентских сайта с шапкой и подвалом по шаблонам сайта: сайт вымышленной компании на стандартной теме и магазин на теме магазина.
 *   docker exec <стенд>-php php /app/new/vendor/skeeks/cms-site-blocks/tests/stand/example-area.php 8154
 * Печатает адреса. Имена *.localhost браузер сам ведёт на этот компьютер. Повторный запуск собирает оба сайта заново.
 * С третьим параметром — имя файла: сами сайты без единого шаблона, а их шаблоны и места — в этот файл: whole.php собирает их через API.
 */
require __DIR__.'/boot.php';
use skeeks\cms\models\{CmsSite, CmsTree, CmsContentElement};
use skeeks\siteblocks\cache\DataTags;

$port = (int) ($argv[1] ?? 8154);
$planFile = $argv[2] ?? null;
$plan = [];
$db = Yii::$app->db;
$add = function (string $table, array $row) use ($db): int {
    $db->createCommand()->insert("{{%$table}}", $row)->execute();

    return (int) $db->lastInsertID;
};
/** Логотип: настоящий файл хранилища, как после загрузки в админке. */
$logo = function (int $siteId, string $text, array $rgb, array $ink = [40, 40, 40]) use ($add): int {
    $image = imagecreatetruecolor(480, 120);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    imagefilledellipse($image, 60, 60, 96, 96, imagecolorallocate($image, ...$rgb));
    imagefilledellipse($image, 60, 60, 36, 36, imagecolorallocate($image, 255, 255, 255));
    $small = imagecreatetruecolor(9 * strlen($text), 16);
    imagesavealpha($small, true);
    imagefill($small, 0, 0, imagecolorallocatealpha($small, 0, 0, 0, 127));
    imagestring($small, 5, 0, 0, $text, imagecolorallocate($small, ...$ink));
    imagecopyresized($image, $small, 130, 28, 0, 0, min(340, 36 * strlen($text)), 64, imagesx($small), 16);
    $name = strtolower($text).'-'.bin2hex(random_bytes(4)).'.png';
    @mkdir(ROOT_DIR.'/frontend/web/uploads/all/stand', 0777, true);
    imagepng($image, $file = ROOT_DIR."/frontend/web/uploads/all/stand/$name");

    return $add('cms_storage_file', ['cms_site_id' => $siteId, 'cluster_id' => 'local', 'cluster_file' => "stand/$name", 'size' => filesize($file), 'mime_type' => 'image/png', 'extension' => 'png', 'original_name' => $name, 'image_height' => 120, 'image_width' => 480]);
};
$site = function (string $name, string $host, string $theme, array $image, string $phone, string $mail, string $address) use ($add, $db, $logo): CmsSite {
    foreach ($db->createCommand('SELECT cms_site_id FROM {{%cms_site_domain}} WHERE domain=:d', [':d' => $host])->queryColumn() as $old) { // прежний прогон
        $db->createCommand('SET FOREIGN_KEY_CHECKS=0')->execute();
        foreach (['cms_tree', 'cms_content_element', 'cms_theme', 'cms_site_domain', 'cms_site_phone', 'cms_site_email', 'cms_site_address', 'cms_site_social', 'cms_site_view', 'cms_site_view_place', 'shop_store', 'shop_type_price'] as $table) {
            $db->createCommand()->delete("{{%$table}}", ['cms_site_id' => $old])->execute();
        }
        $db->createCommand()->delete('{{%shop_site}}', ['id' => $old])->execute();
        $db->createCommand()->delete('{{%cms_site}}', ['id' => $old])->execute();
        $db->createCommand('SET FOREIGN_KEY_CHECKS=1')->execute();
    }
    $id = $add('cms_site', ['name' => $name, 'is_active' => 1, 'work_time' => '[{"day":["1","2","3","4","5"],"startHour":"09","startMinutes":"00","endHour":"18","endMinutes":"00"}]']);
    $db->createCommand()->update('{{%cms_site}}', ['image_id' => $logo($id, ...$image)], ['id' => $id])->execute();
    $add('cms_site_domain', ['cms_site_id' => $id, 'domain' => $host]);
    $add('cms_theme', ['cms_site_id' => $id, 'code' => $theme, 'is_active' => 1, 'config' => serialize(['logo' => '', 'is_header_auth' => 1, 'is_show_search_block' => 1])]);
    $add('cms_site_phone', ['cms_site_id' => $id, 'value' => $phone, 'name' => 'Отдел продаж']);
    $add('cms_site_email', ['cms_site_id' => $id, 'value' => $mail]);
    $add('cms_site_address', ['cms_site_id' => $id, 'value' => $address, 'latitude' => 55.7, 'longitude' => 37.6]);
    $add('cms_site_social', ['cms_site_id' => $id, 'social_type' => 'telegram', 'url' => 'https://t.me/example']);
    $add('shop_site', ['id' => $id]);

    return Fixture::$site = CmsSite::findOne($id);
};
Fixture::$news = skeeks\cms\models\CmsContent::findOne(1);
$types = $db->createCommand('SELECT code, id FROM {{%cms_tree_type}}')->queryAll(PDO::FETCH_KEY_PAIR);
$tree = function (?CmsTree $parent, string $code, string $name, int $order = 1, array $more = []) use ($types): CmsTree {
    return Fixture::tree(Fixture::$site, $parent, $code, $name, $more + ['priority' => $order, 'tree_type_id' => $types['text'], 'description_full' => "<p>$name — обычная внутренняя страница сайта. Здесь текст, который пишет сотрудник компании.</p>"]);
};
$put = function (string $code, string $source, string $purpose, array $parts, ?array $params = null) use (&$plan, $planFile): string {
    if ($planFile) {
        $plan[Fixture::$site->id]['views'][] = compact('code', 'source', 'purpose', 'parts');

        return $code;
    }
    $store = Fixture::page()->views();
    $view = $store->create($code, $code, $source, $purpose);
    $version = $store->addVersion($view, $parts, '', $params);
    foreach ($store->advice($view, $version) as $issue) {
        echo "  совет, $code: $issue\n";
    }
    $store->publish($view, $version);

    return $code;
};
/** Место шапки или подвала: всего сайта или раздела. */
$assign = function (string $code, string $area, ?string $section = null) use (&$plan, $planFile): void {
    if ($planFile) {
        $plan[Fixture::$site->id]['places'][] = compact('code', 'area', 'section');

        return;
    }
    $store = Fixture::page()->views();
    $store->setAreaPlace($store->find($code), $section);
};

// ---------- сайт компании ----------
Fixture::enter($site('Ромашка', 'romashka.localhost', 'unify', ['Romashka', [226, 160, 40]], '+7 (495) 000-11-22', 'hello@example.test', 'Москва, ул. Примерная, 5'));
// Логотип — как у большинства клиентов, в настройках темы, и отдельный светлый для тёмного подвала.
$src = fn (array $rgb, array $ink) => skeeks\cms\models\CmsStorageFile::findOne($logo((int) Fixture::$site->id, 'Romashka', $rgb, $ink))->src;
$db->createCommand()->update('{{%cms_theme}}', ['config' => serialize(['logo' => $src([226, 120, 40], [40, 40, 40]), 'footer_logo' => $src([226, 160, 40], [255, 255, 255]), 'is_header_auth' => 1, 'is_show_search_block' => 1])], ['cms_site_id' => Fixture::$site->id])->execute();
$root = $tree(null, '', 'Главная', 1, ['tree_type_id' => $types['main'], 'view_file' => 'html-content', 'description_full' => '<main class="rm-page"><h1>Уборка квартир и офисов</h1><p>Приезжаем в день обращения, работаем со своими средствами.</p><p><a href="#sx-callback" data-toggle="modal">Рассчитать стоимость</a></p></main>']);
$services = $tree($root, 'uslugi', 'Услуги', 1);
$flat = $tree($services, 'kvartiry', 'Уборка квартир', 1);
$tree($flat, 'posle-remonta', 'После ремонта', 1);
$tree($flat, 'generalnaya', 'Генеральная', 2);
$tree($services, 'ofisy', 'Уборка офисов', 2);
$tree($services, 'okna', 'Мытьё окон', 3);
$tree($root, 'ceny', 'Цены', 2);
$blog = $tree($root, 'blog', 'Статьи', 3, ['tree_type_id' => $types['blog']]);
$about = $tree($root, 'o-kompanii', 'О компании', 4);
$tree($root, 'kontakty', 'Контакты', 5, ['view_file' => 'contacts']);
$tree($root, 'akciya', 'Весенняя уборка со скидкой', 6, ['view_file' => 'html-content', 'description_full' => '<main class="rm-page"><h1>Весенняя уборка — минус 20%</h1><p>Рекламная страница: шапка короткая, без меню.</p></main>']);
$tree($services, 'o-nas', 'О нас', 9, ['redirect_tree_id' => $about->id]);
$post = Fixture::element('post', ['content_id' => 1, 'tree_id' => $blog->id, 'code' => 'kak-myt-okna', 'name' => 'Как мыть окна без разводов', 'description_short' => '<p>Коротко о главном.</p>', 'description_full' => '<p>Подойдёт тёплая вода и микрофибра.</p>']);

$css = <<<'CSS'
.rm-head{position:sticky;top:0;z-index:30;background:var(--site-color-bg,#fff);color:#263238;border-bottom:1px solid #e3e8ea;font-size:16px}
.rm-head__row{display:flex;align-items:center;gap:24px;max-width:1200px;margin:0 auto;padding:12px 16px;box-sizing:border-box}
.rm-logo{flex:none}.rm-logo img{display:block;width:auto;height:44px}
.rm-menu{display:flex;gap:4px;margin:0;padding:0;list-style:none}
.rm-menu__item{position:relative}
.rm-menu__link{display:block;padding:10px;color:inherit;text-decoration:none;white-space:nowrap}
.rm-menu__link:hover,.rm-menu__link--open{color:#b86e00}
.rm-menu__sub{position:absolute;left:0;top:100%;min-width:220px;margin:0;padding:8px 0;list-style:none;background:#fff;box-shadow:0 12px 30px rgba(0,0,0,.14);border-radius:8px;visibility:hidden;opacity:0}
.rm-menu__item:hover>.rm-menu__sub,.rm-menu__item:focus-within>.rm-menu__sub{visibility:visible;opacity:1}
.rm-tools{display:flex;align-items:center;gap:16px;margin-left:auto}
.rm-phone{font-weight:700;color:inherit;white-space:nowrap}
.rm-search{display:flex;align-items:center;border:1px solid #cfd8dc;border-radius:8px;overflow:hidden}
.rm-search .sx-part-search__field{margin:0}.rm-search .sx-part-search__label{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
.rm-search .sx-part-search__input{width:130px;height:40px;padding:0 10px;border:0;background:none;font-size:16px}
.rm-search .sx-part-search__button{height:40px;padding:0 12px;border:0;background:#eceff1;color:inherit}
.rm-burger{display:none}
@media(max-width:1199px){.rm-menu{display:none}.rm-burger{display:inline-block}}
@media(max-width:899px){.rm-head__row{gap:12px}.rm-tools{gap:10px;min-width:0}.rm-search{min-width:0}.rm-search .sx-part-search__input{width:90px}}
@media(max-width:599px){.rm-head__row{flex-wrap:wrap;gap:8px 12px}.rm-logo img{height:28px}.rm-tools{gap:8px}.rm-search{order:9;width:100%}.rm-search .sx-part-search__field{flex:1}.rm-search .sx-part-search__input{width:100%}.rm-login{display:none}.rm-tools{display:contents}.rm-phone{margin-left:auto}.rm-burger .sx-part-menu__label{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}}
.rm-page{max-width:1200px;margin:0 auto;padding:48px 16px}
CSS;
$menu = '<li class="{{ p }}-menu__item"><a class="{{ p }}-menu__link{% if item.open %} {{ p }}-menu__link--open{% endif %}" href="{{ item.url }}"{% if item.active %} aria-current="page"{% endif %}>{{ item.name }}</a>{% if item.items.size > 0 %}<ul class="{{ p }}-menu__sub">{% for sub in item.items %}<li><a class="{{ p }}-menu__link" href="{{ sub.url }}">{{ sub.name }}</a></li>{% endfor %}</ul>{% endif %}</li>';
$prefix = fn (string $text, string $p) => str_replace('{{ p }}', $p, $text);
$put('rm-menu', 'menu', 'card', ['wrapper' => '<nav aria-label="Разделы"><ul class="rm-menu">{{ items }}</ul></nav>', 'item' => $prefix($menu, 'rm')]);
$put('rm-phone', 'contacts', 'card', ['item' => '<a class="rm-phone" href="{{ item.phones[0].url }}">{{ item.phones[0].value }}</a>']);
$logoTag = '<a class="rm-logo" href="{{ site.url }}">{% if site.logo %}<img src="{{ site.logo | thumb: 480, 120 }}" alt="{{ site.name }}">{% else %}{{ site.name }}{% endif %}</a>';
$phone = '<sx-block type="contacts" view="rm-phone"></sx-block>';
$header = $put('rm-header', '', 'header', ['css' => $css, 'item' => "<header class=\"rm-head\"><div class=\"rm-head__row\">\n$logoTag\n<sx-block type=\"menu\" limit=\"5\" view=\"rm-menu\"></sx-block>\n<div class=\"rm-tools\">{% part \"search\", class: \"rm-search\" %}\n$phone\n{% part \"login\", class: \"rm-login\" %}\n{% part \"mobile-menu\", class: \"rm-burger\", label: \"Меню\" %}</div>\n</div></header>"]);
$short = $put('rm-header-short', '', 'header', ['css' => $css, 'item' => "<header class=\"rm-head rm-head--short\"><div class=\"rm-head__row\">$logoTag<div class=\"rm-tools\">$phone</div></div></header>"]);
$put('rm-contacts', 'contacts', 'card', ['item' => '<address class="rm-foot__contacts">{% for p in item.phones %}<a href="{{ p.url }}">{{ p.value }}</a>{% endfor %}{% for m in item.emails %}<a href="{{ m.url }}">{{ m.value }}</a>{% endfor %}{% for a in item.addresses %}<span>{{ a.value }}</span>{% endfor %}{% for s in item.schedule %}<span>{{ s.days }} {{ s.from }}–{{ s.to }}</span>{% endfor %}{% for s in item.socials %}<a href="{{ s.url }}" rel="noopener">{{ s.name }}</a>{% endfor %}</address>']);
$put('rm-foot-menu', 'menu', 'card', ['wrapper' => '<ul class="rm-foot__menu">{{ items }}</ul>', 'item' => '<li><a href="{{ item.url }}">{{ item.name }}</a></li>']);
$footer = $put('rm-footer', '', 'footer', ['css' => '.rm-foot{background:#263238;color:#eceff1;font-size:16px}.rm-foot__legal{max-width:1200px;margin:0 auto;padding:16px;font-size:14px;opacity:.85}.rm-foot__row{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:32px;max-width:1200px;margin:0 auto;padding:40px 16px;box-sizing:border-box}.rm-foot a{color:inherit}.rm-foot__menu{margin:0;padding:0;list-style:none}.rm-foot__menu a,.rm-foot__contacts>*{display:block;padding:6px 0}.rm-foot__contacts{margin:0;font-style:normal}',
    'item' => '<footer class="rm-foot"><div class="rm-foot__row"><div><p><img src="{{ site.footer_logo | thumb: 480, 120 }}" alt="{{ site.name }}" height="40"></p><p>Уборка квартир и офисов.</p><p><a href="#sx-callback" data-toggle="modal">Заказать звонок</a></p></div><sx-block type="menu" root="uslugi" view="rm-foot-menu"></sx-block><sx-block type="contacts" view="rm-contacts"></sx-block></div><p class="rm-foot__legal">© {{ site.year }} {{ site.name }} · <a href="/~legal-privacy-policy">Политика конфиденциальности</a> · <a href="/~legal-personal-data">Обработка персональных данных</a></p></footer>']);
$assign($header, 'header');
$assign($footer, 'footer');
$assign($short, 'header', 'akciya');
$store = Fixture::page()->views();
echo 'Мешает ли проект: '.(implode('; ', [...$store->areaWarnings('header'), ...$store->areaWarnings('footer')]) ?: 'нет')."\n";
$urls = ['главная' => '/', 'внутренняя' => '/uslugi/kvartiry', 'статья' => "/kak-myt-okna-$post", 'короткая шапка' => '/akciya', 'раздел-ссылка' => '/uslugi/o-nas', 'поиск' => '/~search?q=окна', 'вход' => '/~login', 'нет такой' => '/net-takoy'];
echo "Сайт компании:\n";
foreach ($urls as $name => $url) {
    echo "  $name: http://romashka.localhost:$port$url\n";
}

// ---------- магазин ----------
Fixture::enter($site('Гвоздь', 'gvozd.localhost', 'unify_shop', ['Gvozd', [40, 110, 180]], '+7 (495) 000-33-44', 'shop@example.test', 'Москва, ул. Складская, 7'));
$root = $tree(null, '', 'Главная', 1, ['tree_type_id' => $types['main'], 'view_file' => 'html-content', 'description_full' => '<main class="gv-page"><h1>Инструмент и крепёж</h1><p><a href="/catalog">Перейти в каталог</a></p></main>']);
$catalog = $tree($root, 'catalog', 'Каталог', 1, ['tree_type_id' => $types['catalog'], 'description_full' => '']);
$tools = $tree($catalog, 'instrument', 'Инструмент', 1, ['tree_type_id' => $types['catalog'], 'description_full' => '']);
$tree($catalog, 'krepezh', 'Крепёж', 2, ['tree_type_id' => $types['catalog'], 'description_full' => '']);
$tree($root, 'dostavka', 'Доставка', 2);
$tree($root, 'kontakty', 'Контакты', 3, ['view_file' => 'contacts']);
$db->createCommand()->update('{{%shop_site}}', ['catalog_cms_tree_id' => $catalog->id], ['id' => Fixture::$site->id])->execute();
$warehouse = $add('shop_store', ['cms_site_id' => Fixture::$site->id, 'name' => 'Склад']);
$price = $add('shop_type_price', ['cms_site_id' => Fixture::$site->id, 'name' => 'Розничная', 'is_default' => 1]);
$products = [];
foreach (['Молоток слесарный 500 г' => 690, 'Отвёртка крестовая PH2' => 240, 'Дрель-шуруповёрт 18 В' => 7490] as $name => $sum) {
    $id = Fixture::element("p$sum", ['content_id' => 7, 'tree_id' => $tools->id, 'code' => "tovar-$sum", 'name' => $name, 'description_full' => '<p>Описание товара.</p>']);
    $add('shop_product', ['id' => $id, 'quantity' => 12, 'measure_code' => '796']);
    $add('shop_product_price', ['product_id' => $id, 'type_price_id' => $price, 'price' => $sum, 'currency_code' => 'RUB']);
    $add('shop_store_product', ['shop_store_id' => $warehouse, 'shop_product_id' => $id, 'quantity' => 12, 'name' => $name, 'external_id' => "x$id"]);
    $products[] = $id;
}
$put('gv-menu', 'menu', 'card', ['wrapper' => '<nav aria-label="Разделы"><ul class="gv-menu">{{ items }}</ul></nav>', 'item' => $prefix($menu, 'gv')]);
$put('gv-contacts', 'contacts', 'card', ['item' => '<a class="gv-phone" href="{{ item.phones[0].url }}">{{ item.phones[0].value }}</a>']);
$css = strtr($css, ['.rm-' => '.gv-', '#b86e00' => '#1f5f9c']).'.gv-foot{background:#17324d;color:#fff;padding:32px 16px}.gv-foot a{color:inherit}.gv-foot__row{max-width:1200px;margin:0 auto;display:flex;flex-wrap:wrap;gap:24px;justify-content:space-between}';
$store = Fixture::page()->views();
$gvHeader = $put('gv-header', '', 'header', ['css' => $css, 'item' => strtr("<header class=\"gv-head\"><div class=\"gv-head__row\">$logoTag<sx-block type=\"menu\" view=\"gv-menu\"></sx-block><div class=\"gv-tools\">{% part \"search\", class: \"gv-search\", label: \"Поиск товаров\" %}<sx-block type=\"contacts\" view=\"gv-contacts\"></sx-block><a href=\"/shop/cart\">Корзина</a>{% part \"login\", class: \"gv-login\" %}{% part \"mobile-menu\", class: \"gv-burger\", root: \"catalog\", label: \"Каталог\" %}</div></div></header>", ['rm-' => 'gv-'])]);
$gvFooter = $put('gv-footer', '', 'footer', ['item' => '<footer class="gv-foot"><div class="gv-foot__row"><b>© {{ site.year }} {{ site.name }}</b><sx-block type="contacts" view="gv-contacts"></sx-block><a href="/~legal-privacy-policy">Политика конфиденциальности</a></div></footer>']);
$assign($gvHeader, 'header');
$assign($gvFooter, 'footer');
$planFile and file_put_contents($planFile, json_encode($plan, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
DataTags::invalidate([DataTags::site(), DataTags::schema()]);
exec('rm -rf '.ROOT_DIR.'/frontend/runtime/cache');
echo "Магазин:\n";
foreach (['главная' => '/', 'каталог' => '/catalog/instrument', 'товар' => "/tovar-690-{$products[0]}", 'корзина' => '/shop/cart', 'поиск' => '/~search?q=молоток', 'вход' => '/~login'] as $name => $url) {
    echo "  $name: http://gvozd.localhost:$port$url\n";
}
