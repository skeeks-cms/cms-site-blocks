<?php
/**
 * Как секции стояли раньше.
 *
 * @var $this yii\web\View
 * @var $tree skeeks\cms\models\CmsTree
 * @var $state skeeks\siteblocks\section\PageState
 * @var $orders skeeks\siteblocks\models\CmsSiteSectionOrder[]
 * @var $names array<int, string>
 */
use skeeks\cms\backend\widgets\BackendSurfaceWidget;
use skeeks\cms\backend\widgets\EmptyStateWidget;
use skeeks\siteblocks\admin\SectionsPage;
use skeeks\siteblocks\assets\SectionsAsset;
use skeeks\siteblocks\section\SectionStore;
use yii\helpers\Html;

SectionsAsset::register($this);
$this->title = 'Как секции стояли раньше';
$url = SectionsPage::url('restore-order', ['tree' => $tree->id]);
?>
<div class="sx-sections" data-revision="<?= Html::encode($state->orderState()) ?>">
    <?php if (!$orders) : ?>
        <?= EmptyStateWidget::widget(['config' => ['icon' => 'fa fa-history', 'title' => 'Секции ещё не переставляли', 'description' => 'Здесь появится каждый прежний порядок, и любой можно будет вернуть.']]) ?>
    <?php else : ?>
        <?php BackendSurfaceWidget::begin(['title' => 'Как секции стояли раньше', 'hint' => 'Возврат порядка не меняет сами секции. Новые, которых тогда не было, встанут в конец.', 'headerBordered' => true, 'bodyFlush' => true]); ?>
        <ol class="sx-sections__list sx-sections__list--history">
            <?php foreach ($orders as $i => $order) :
                $known = array_values(array_filter(array_map(fn ($id) => $names[$id] ?? null, $order->ids()))); ?>
                <li class="sx-sections__row">
                    <div class="sx-sections__main">
                        <div><b><?= Html::encode(SectionsPage::who($order)) ?></b> <?php if ($i === 0) : ?><span class="sx-status sx-status--success">Сейчас на сайте</span><?php endif; ?></div>
                        <div class="sx-sections__chain"><?= Html::encode(implode(' → ', $known)) ?></div>
                    </div>
                    <?php if ($i && SectionStore::isEnabled()) : ?>
                        <div class="sx-sections__actions"><button type="button" class="sx-button sx-button--secondary sx-button--sm" data-sections-restore="<?= Html::encode($url) ?>" data-field="order" data-value="<?= (int) $order->id ?>" data-title="Вернуть этот порядок?" data-text="Нынешний порядок останется в истории.">Вернуть</button></div>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php BackendSurfaceWidget::end(); ?>
    <?php endif; ?>
</div>
