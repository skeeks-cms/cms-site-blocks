<?php
namespace skeeks\siteblocks\page;

use skeeks\cms\models\CmsContentElement;

/** Открытая страница записи содержимого. Крошки и метаданные поставил контроллер ядра. */
final class ContentPage implements OpenedPage
{
    public function __construct(private readonly CmsContentElement $model) {}

    public function head(bool $isShown): void
    {
        if ($isShown) {
            return;
        }
        // Путь, который на сайте собирает контроллер.
        \Yii::$app->breadcrumbs->parts = [];
        if ($this->model->cmsTree) {
            \Yii::$app->breadcrumbs->setPartsByTree($this->model->cmsTree);
            \Yii::$app->breadcrumbs->append(['url' => $this->model->url, 'name' => $this->model->name]);
        }
    }

    public function themeParts(): array
    {
        return [];
    }

    public function part(PagePart $part): string
    {
        return $part->name === 'schema' ? PagePart::article($this->model, $part->args['type']) : PagePart::breadcrumbs($part->args['class'] ?? '');
    }
}
