<?php
// Обрезка картинок: настоящие файлы, настоящий адрес уменьшенной картинки, размер и содержимое готового файла.
require_once __DIR__.'/key.php';
use skeeks\cms\components\storage\SkeeksSuppliersCluster;
use skeeks\cms\models\StorageFile;
use skeeks\siteblocks\BlockHost;
use skeeks\siteblocks\cache\BlockCache;
use skeeks\siteblocks\imaging\Crop;
use skeeks\siteblocks\source\SourceContext;

$folder = '/app/new/frontend/web/uploads/sx-crop';
@mkdir($folder, 0777, true);
/** Верхняя треть красная, середина зелёная, низ синий; слева и справа — чёрные края. */
$draw = function (string $name, int $w, int $h) use ($folder): string {
    $image = imagecreatetruecolor($w, $h);
    foreach ([[255, 0, 0], [0, 255, 0], [0, 0, 255]] as $i => $rgb) {
        imagefilledrectangle($image, 0, (int) ($h * $i / 3), $w, (int) ($h * ($i + 1) / 3), imagecolorallocate($image, ...$rgb));
    }
    $black = imagecolorallocate($image, 0, 0, 0);
    imagefilledrectangle($image, 0, 0, (int) ($w / 10), $h, $black);
    imagefilledrectangle($image, $w - (int) ($w / 10), 0, $w, $h, $black);
    imagepng($image, "$folder/$name.png");

    return "$folder/$name.png";
};
$make = function (string $from, int $w, int $h, string $edge) use ($folder): GdImage {
    $to = "$folder/".bin2hex(random_bytes(4)).'.png';
    (new Crop(['w' => $w, 'h' => $h, 'e' => $edge]))->setOriginalRootFilePath($from)->setNewRootFilePath($to)->save();

    return imagecreatefrompng($to);
};
$color = function (GdImage $image, float $x, float $y): string {
    $rgb = imagecolorsforindex($image, imagecolorat($image, (int) ((imagesx($image) - 1) * $x), (int) ((imagesy($image) - 1) * $y)));
    foreach (['red', 'green', 'blue'] as $name) {
        if ($rgb[$name] > 150) {
            return $name;
        }
    }

    return 'black';
};
$size = fn (GdImage $image) => [imagesx($image), imagesy($image)];

test('crop.sizes', function () use ($draw, $make, $color, $size) {
    // высокая: точный размер без полей, верх или середина на выбор
    $tall = $draw('tall', 600, 1800);
    $top = $make($tall, 300, 200, 'top');
    $center = $make($tall, 300, 200, 'center');
    same([[300, 200], [300, 200]], [$size($top), $size($center)]);
    same(['red', 'green', 'black'], [$color($top, 0.5, 0.5), $color($center, 0.5, 0.5), $color($center, 0.02, 0.5)], 'края картинки на месте, полей нет');
    // широкая: режутся бока
    $wide = $make($draw('wide', 1800, 300), 300, 200, 'center');
    same([[300, 200], 'red', 'blue', 'green'], [$size($wide), $color($wide, 0.02, 0.05), $color($wide, 0.98, 0.95), $color($wide, 0.02, 0.5)]);
    // маленькая: пропорции те же, без растягивания
    $small = $draw('small', 90, 200);
    same([[90, 60], [90, 60], [1, 1]], [$size($make($small, 300, 200, 'center')), $size($make($small, 300, 200, 'top')), $size($make($draw('dot', 1, 1), 3000, 1, 'center'))]);
    same('red', $color($make($small, 300, 200, 'top'), 0.5, 0.3));
    foreach ([[7, 13, 333], [999, 1000, 77], [100, 33, 50], [641, 359, 640]] as [$w, $h, $side]) { // округление не оставляет пустого края
        $image = $make($draw('odd', $w, $h), $side, $side, 'center');
        $edge = min($w, $h, $side);
        same([$edge, $edge], $size($image), "$w×$h → $side");
    }
});
test('crop.limits', function () {
    foreach ([['w' => 0, 'h' => 10], ['w' => 10, 'h' => 3001], ['w' => 'x', 'h' => 1], ['w' => 10], ['w' => 10, 'h' => 10, 'e' => '../x']] as $config) { // адрес с параметрами может составить кто угодно
        try {
            new Crop($config);
        } catch (yii\base\InvalidArgumentException) {
            continue;
        }
        throw new Exception('принято: '.json_encode($config));
    }
});
test('crop.template', function () {
    $url = function (string $call): string {
        view('pic', 'content', "{{ item.image | $call }}");

        return html_entity_decode(show(block(news('view="pic" ids="'.Fixture::$ids['first'].'"'))));
    };
    [$inset, $crop, $top] = [$url('thumb: 600, 400'), $url('thumb: 600, 400, "crop"'), $url('thumb: 600, 400, "crop", "top"')];
    ok(str_contains($inset, 'filters-Thumbnail') && !str_contains($inset, 'e='), "без третьего параметра — как раньше: $inset");
    ok(str_contains($crop, 'siteblocks-imaging-Crop') && str_contains($crop, 'e=center') && str_contains($top, 'e=top'), "$crop $top");
    foreach (['thumb: 600, 400, "fill"' => 'только "crop"', 'thumb: 600, 400, "crop", "left"' => 'Край в thumb', 'thumb: 0, 400, "crop"' => 'от 1 до 3000', 'thumb: 600, 3001' => 'от 1 до 3000', 'thumb: 600, 400, 1' => 'только "crop"', 'thumb: 600' => 'число параметров'] as $call => $says) {
        ok(str_contains(refusal(fn () => view('pic', 'content', "{{ item.image | $call }}")), $says), "$call: ".refusal(fn () => view('pic', 'content', "{{ item.image | $call }}")));
    }
});
test('crop.http', function () {
    // по адресу из шаблона приходит файл точного размера; чужие параметры отклоняются
    $source = '/uploads/sx-crop/tall.png';
    $url = Yii::$app->imaging->thumbnailUrlOnRequest($source, new Crop(['w' => 240, 'h' => 160, 'e' => 'top']), 'photo', false);
    $get = function (string $url): array {
        $curl = curl_init('http://127.0.0.1:8094'.$url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['Host: stand.test'], CURLOPT_TIMEOUT => 20]);
        $body = (string) curl_exec($curl);

        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body];
    };
    [$status, $body] = $get($url);
    same([200, 240, 160], [$status, ...array_slice((array) @getimagesizefromstring($body), 0, 2)], $url);
    // адрес, который выводит шаблон: новое имя, готового файла ещё нет, и фильтр создаёт само ядро
    view('pic-http', 'content', '{{ item.image | thumb: 60, 40, "crop", "top" }}');
    $shown = html_entity_decode(strip_tags(show(block(news('view="pic-http" ids="'.Fixture::$ids['first'].'"')))));
    ok(str_contains($shown, 'siteblocks-imaging-Crop'), $shown);
    foreach ([false, true] as $webp) {
        $new = Yii::$app->imaging->thumbnailUrlOnRequest($source, new Crop(['w' => 90, 'h' => 60, 'e' => 'center']), 'photo-'.bin2hex(random_bytes(4)), $webp);
        [$status, $body] = $get($new);
        $info = (array) @getimagesizefromstring($body);
        same([200, 90, 60, $webp ? 'image/webp' : 'image/png'], [$status, $info[0] ?? 0, $info[1] ?? 0, $info['mime'] ?? ''], $new);
    }
    $other = Yii::$app->imaging->thumbnailUrlOnRequest($source, new Crop(['w' => 241, 'h' => 161, 'e' => 'top']), 'photo', false);
    same(404, $get(str_replace('w=241', 'w=2400', $other))[0], 'параметры без подписи');
});
test('crop.supplier', function () {
    // картинка поставщика лежит не на сайте: резать нечего, отдаётся готовый вид и предупреждение
    $supplier = new class extends StorageFile {
        public function getCluster() { return new SkeeksSuppliersCluster; }
    };
    $supplier->setAttributes(['id' => 5, 'extension' => 'jpg', 'cluster_id' => 'sx'], false);
    $supplier->sx_data = ['src' => 'https://cdn.test/a.jpg', 'previews' => ['medium' => ['src' => 'https://cdn.test/a-m.jpg']]];
    $context = new SourceContext(Fixture::$site, new BlockCache(Yii::$app->cache, 60));
    $image = $context->image($supplier, 'x');
    ok($image !== null, 'картинка');
    $host = new BlockHost($context);
    same(['https://cdn.test/a-m.jpg', []], [$host->thumb($image, 600, 400), $context->notices]);
    same(['https://cdn.test/a-m.jpg', 'thumb.crop'], [$host->thumb($image, 600, 400, 'top'), $context->notices[0][0] ?? '']);
});
