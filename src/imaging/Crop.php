<?php
namespace skeeks\siteblocks\imaging;

use Imagine\Image\Box;
use Imagine\Image\Point;
use skeeks\cms\components\imaging\Filter;
use skeeks\cms\models\StorageFile;
use skeeks\imagine\Image;
use yii\base\InvalidArgumentException;

/**
 * Картинка точно заданных пропорций, без полей: лишнее обрезается. Штатный Thumbnail края не выбирает, а картинку меньше размера
 * вписывает с полями.
 *
 * Меньшая картинка не растягивается: пропорции те же, размер — сколько есть. Адрес с параметрами может составить кто угодно,
 * поэтому пределы проверяются и здесь.
 */
final class Crop extends Filter
{
    public const EDGES = ['center', 'top'];
    public const MAX = 3000;

    public $w;
    public $h;
    /** Что остаётся у слишком высокой картинки: середина или верх. */
    public $e = 'center';

    public function init()
    {
        parent::init();
        foreach (['w', 'h'] as $side) {
            if (!is_numeric($this->$side) || (int) $this->$side < 1 || (int) $this->$side > self::MAX) {
                throw new InvalidArgumentException('Размер картинки — от 1 до '.self::MAX);
            }
            $this->$side = (int) $this->$side;
        }
        if (!in_array($this->e, self::EDGES, true)) {
            throw new InvalidArgumentException('Край картинки: '.implode(', ', self::EDGES));
        }
    }

    /** @return array{0: int, 1: int} размер готовой картинки */
    public function size(int $width, int $height): array
    {
        $scale = min(1, $width / $this->w, $height / $this->h);

        return [max(1, (int) round($this->w * $scale)), max(1, (int) round($this->h * $scale))];
    }

    public function getDimensions(StorageFile $cmsStorageFile)
    {
        if (!$cmsStorageFile->image_width || !$cmsStorageFile->image_height) {
            return [];
        }
        [$width, $height] = $this->size((int) $cmsStorageFile->image_width, (int) $cmsStorageFile->image_height);

        return ['width' => $width, 'height' => $height];
    }

    protected function _save()
    {
        $image = Image::getImagine()->open($this->_originalRootFilePath);
        // Снимок с телефона лежит на боку, как его повернуть — в EXIF; так же поступает штатный Thumbnail.
        $exif = function_exists('exif_read_data') ? @exif_read_data($this->_originalRootFilePath) : false;
        $turn = [3 => 180, 6 => 90, 8 => -90][(int) ($exif['Orientation'] ?? 0)] ?? 0;
        $turn and $image->rotate($turn);
        $from = $image->getSize();
        [$width, $height] = $this->size($from->getWidth(), $from->getHeight());
        $scale = max($width / $from->getWidth(), $height / $from->getHeight());
        // Округление вверх: иначе по краю не хватило бы одной точки.
        $cover = new Box(max($width, (int) ceil($from->getWidth() * $scale - 1e-6)), max($height, (int) ceil($from->getHeight() * $scale - 1e-6)));
        $top = $this->e === 'top' ? 0 : intdiv($cover->getHeight() - $height, 2);
        $quality = min(100, max(10, (int) \Yii::$app->seo->img_preview_quality));
        $image->resize($cover)->crop(new Point(intdiv($cover->getWidth() - $width, 2), $top), new Box($width, $height))
            ->save($this->_newRootFilePath, ['jpeg_quality' => $quality, 'webp_quality' => $quality]);
    }
}
