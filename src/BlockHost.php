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
    /** @var list<ElementPlace> */
    private array $places = [];

    /**
     * @param list<class-string<template\liquid\element\ElementTag>> $elements рабочие элементы источника этого блока
     * @param string $mark случайное для каждого запроса
     */
    public function __construct(private readonly SourceContext $context, private readonly array $elements = [], private readonly string $mark = '') {}

    public function thumb(array $image, int $width, int $height, ?string $crop = null): string
    {
        if (empty($image['file_id']) && $this->context->isAddress((string) ($image['src'] ?? ''))) {
            $this->context->notice('thumb.address', 'Картинка задана адресом, а не файлом хранилища сайта: уменьшить её нельзя, выведена как есть. Задайте размер в CSS');

            return (string) $image['src'];
        }
        [$file, $name, $isLogo] = $this->context->file((int) ($image['file_id'] ?? 0))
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
        ] + ($isLogo && in_array(strtolower((string) $file->extension), ['png', 'webp', 'gif'], true) ? ['ta' => 0] : []) + [
            'sx_preview' => match (true) {
                max($width, $height) <= 200 => SkeeksSuppliersCluster::IMAGE_PREVIEW_SMALL,
                max($width, $height) <= 700 => SkeeksSuppliersCluster::IMAGE_PREVIEW_MEDIUM,
                default => SkeeksSuppliersCluster::IMAGE_PREVIEW_BIG,
            },
        ]), $name)->src;
    }

    /** На месте элемента в выводе движка — метка, как у готовой части: сам он рисуется при показе (ElementSource). */
    public function element(string $name, array $record, array $args): string
    {
        foreach ($this->elements as $element) {
            if ($element::tagName() === $name) {
                $this->places[] = new ElementPlace($name, $record, $args);
                $i = array_key_last($this->places);

                return "<sx-{$this->mark}-e$i></sx-{$this->mark}-e$i>";
            }
        }
        throw new TemplateError('element.unknown', "Рабочий элемент «{$name}» ни один пакет не подключил");
    }

    /** @return list<string|ElementPlace> куски HTML и места элементов по порядку */
    public function split(string $html): array
    {
        $pieces = [];
        foreach ($this->places ? Pcre::split("~<sx-{$this->mark}-e(\\d+)></sx-{$this->mark}-e\\1>~", $html, -1, PREG_SPLIT_DELIM_CAPTURE) : [$html] as $i => $piece) {
            if ($i % 2) {
                $pieces[] = $this->places[(int) $piece];
            } elseif ($piece !== '') {
                $pieces[] = $piece;
            }
        }

        return $pieces;
    }
}
