<?php
namespace skeeks\siteblocks;

use Imagine\Image\ManipulatorInterface;
use skeeks\cms\components\imaging\filters\Thumbnail;
use skeeks\cms\components\storage\ClusterLocal;
use skeeks\cms\components\storage\SkeeksSuppliersCluster;
use skeeks\siteblocks\imaging\Crop;
use skeeks\siteblocks\source\SourceContext;
use skeeks\siteblocks\template\RenderHost;
use skeeks\siteblocks\template\TemplateError;

/** Уменьшенные картинки: штатный механизм ядра, только для файлов этого показа. */
final class BlockHost implements RenderHost
{
    public function __construct(private readonly SourceContext $context) {}

    public function thumb(array $image, int $width, int $height, ?string $crop = null): string
    {
        [$file, $name] = $this->context->file((int) ($image['file_id'] ?? 0))
            ?? throw new TemplateError('filter.thumb', 'Картинка не из данных этого блока');

        if ($crop !== null) {
            if ($file->cluster instanceof ClusterLocal && \Yii::$app->imaging->isAllowExtension((string) $file->extension)) {
                return (string) \Yii::$app->imaging->getPreview($file, new Crop(['w' => $width, 'h' => $height, 'e' => $crop]), $name)->src;
            }
            // Файл лежит не на сайте (картинка поставщика по адресу) или это не растр: резать нечего, отдаётся готовый вид.
            $this->context->notice('thumb.crop', 'Картинку поставщика, SVG и файл из внешнего хранилища обрезать нельзя, она выведена целиком: задайте в CSS object-fit: cover');
        }

        return (string) \Yii::$app->imaging->getPreview($file, new Thumbnail([
            'w' => $width, 'h' => $height, 'm' => ManipulatorInterface::THUMBNAIL_INSET,
            'sx_preview' => match (true) {
                max($width, $height) <= 200 => SkeeksSuppliersCluster::IMAGE_PREVIEW_SMALL,
                max($width, $height) <= 700 => SkeeksSuppliersCluster::IMAGE_PREVIEW_MEDIUM,
                default => SkeeksSuppliersCluster::IMAGE_PREVIEW_BIG,
            },
        ]), $name)->src;
    }

    public function element(string $name, array $record, array $args): string
    {
        throw new TemplateError('element.unknown', "Рабочий элемент «{$name}» ни один пакет не подключил");
    }
}
