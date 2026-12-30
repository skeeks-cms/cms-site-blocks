<?php
/**
 * Вкладка «Секции» раздела. Обновляется тем же запросом: скрипт перечитывает страницу и заменяет #sx-sections.
 *
 * @var $this yii\web\View
 * @var $page skeeks\siteblocks\admin\SectionsPage
 */
use skeeks\cms\backend\widgets\BackendSurfaceWidget;
use skeeks\cms\backend\widgets\EmptyStateWidget;
use skeeks\cms\backend\widgets\sortable\assets\BackendSortableAdapterAsset;
use skeeks\siteblocks\admin\SectionsPage;
use skeeks\siteblocks\assets\SectionsAsset;
use skeeks\siteblocks\section\PageState;
use skeeks\siteblocks\section\SectionStore;
use yii\helpers\Html;

SectionsAsset::register($this);
BackendSortableAdapterAsset::register($this);
$treeId = (int) $page->tree->id;
$rows = $page->rows();
$isPage = PageState::isPage($page->tree);
$canAdd = SectionStore::isEnabled();
$day = fn (?string $moment) => $moment === null ? null : date_create_immutable($moment, new DateTimeZone('UTC'))->format(str_ends_with($moment, '00:00') ? 'd.m.Y' : 'd.m.Y H:i');
$period = fn (array $row) => implode(' ', array_filter([$row['from'] ? 'с '.$day($row['from']) : null, $row['until'] ? 'до '.$day($row['until']) : null]));
$status = fn (array $row) => match ($row['status']) {
    'hidden' => ['', 'Скрыта'],
    'waiting' => ['', 'Появится '.$day($row['from'])],
    'expired' => ['sx-status--warning', 'Срок вышел '.$day($row['until'])],
    default => ['sx-status--success', $row['until'] ? 'На сайте до '.$day($row['until']) : 'На сайте'],
};
$add = $canAdd ? Html::a('Добавить секцию', SectionsPage::url('edit', ['tree' => $treeId], true), ['class' => 'sx-button sx-button--primary', 'data-sections-window' => 1]) : '';
$open = Html::a('Открыть страницу', $page->tree->url, ['class' => 'sx-button sx-button--secondary', 'target' => '_blank', 'rel' => 'noopener']);
?>
<div id="sx-sections" class="sx-sections sx-surface-stack" data-order="<?= Html::encode($page->state->orderState()) ?>" data-order-url="<?= Html::encode(SectionsPage::url('order', ['tree' => $treeId])) ?>">
    <?php if (!$isPage) : ?>
        <div class="sx-sections__note sx-sections__note--warning" role="status">
            <b>Сейчас посетитель видит прежний текст раздела, а не эти секции.</b>
            Чтобы показать секции, откройте «Редактирование» и выберите шаблон «Страница из секций».
        </div>
    <?php endif; ?>
    <?php if ($drafts = $page->drafts()) : ?>
        <div class="sx-sections__note" role="status">
            <b>Для этой страницы готовят изменения, на сайте их ещё нет.</b>
            <ul>
                <?php foreach ($drafts as $draft) : ?>
                    <li>«<?= Html::encode($draft['name']) ?>» <span class="sx-sections__muted"><?= Html::encode($draft['author']) ?></span></li>
                <?php endforeach; ?>
            </ul>
            Если поправить те же секции здесь, публикация подготовленного остановится и сообщит об этом.
        </div>
    <?php endif; ?>
    <?php if (!$rows) : ?>
        <?= EmptyStateWidget::widget(['config' => ['icon' => 'fa fa-th-list', 'title' => 'Секций пока нет',
            'description' => trim((string) $page->tree->description_full) === '' ? 'Секция — часть страницы: первый экран, цены, вопросы. Их можно переставлять, скрывать и показывать в нужные даты.'
                : 'Пока нет ни одной секции, посетитель видит прежний текст раздела. После первой секции он с этой страницы уйдёт, но останется в редактировании раздела.',
            'action' => $canAdd ? ['label' => 'Добавить секцию', 'url' => SectionsPage::url('edit', ['tree' => $treeId], true), 'options' => ['data-sections-window' => 1]] : []]]) ?>
    <?php else : ?>
        <?php BackendSurfaceWidget::begin(['title' => 'Секции страницы', 'hint' => 'Посетитель видит их сверху вниз. Перетащите строку, чтобы переставить.', 'actions' => [$open, $add], 'responsive' => true, 'headerBordered' => true, 'bodyFlush' => true]); ?>
        <ol class="sx-sections__list">
            <?php foreach ($rows as $n => $row) :
                [$tone, $label] = $status($row);
                $params = ['tree' => $treeId, 'id' => $row['id']];
                ?>
                <li class="sx-sections__row<?= $row['status'] === 'shown' ? '' : ' sx-sections__row--off' ?>" data-code="<?= Html::encode($row['code']) ?>" data-revision="<?= Html::encode($row['revision']) ?>">
                    <span class="sx-sections__handle" title="Перетащить" aria-hidden="true"><i class="fa fa-grip-vertical"></i></span>
                    <div class="sx-sections__main">
                        <a class="sx-sections__name" href="<?= Html::encode(SectionsPage::url('edit', $params, true)) ?>" data-sections-window="1"><?= Html::encode($row['name']) ?></a>
                        <div class="sx-sections__meta">
                            <span class="sx-status <?= $tone ?>"><?= Html::encode($label) ?></span>
                            <span title="Ссылка на это место страницы">#<?= Html::encode($row['anchor'] === '' ? $row['code'] : $row['anchor']) ?></span>
                            <?php if ($row['status'] === 'hidden' && $period($row) !== '') : ?><span><?= Html::encode($period($row)) ?></span><?php endif; ?>
                            <?php if ($row['has_scripts']) : ?><span>Есть скрипт</span><?php endif; ?>
                            <?php if ($row['question'] !== null) : ?><span class="sx-sections__question" title="Вопрос посетителя, на который отвечает секция"><?= Html::encode($row['question']) ?></span><?php endif; ?>
                        </div>
                        <div class="sx-sections__muted"><?= Html::encode($row['author']) ?></div>
                    </div>
                    <div class="sx-sections__actions">
                        <?php if ($canAdd) : ?>
                            <a class="sx-button sx-button--secondary sx-button--sm" href="<?= Html::encode(SectionsPage::url('edit', $params, true)) ?>" data-sections-window="1">Изменить</a>
                            <button type="button" class="sx-button sx-button--secondary sx-button--sm" data-sections-post="<?= Html::encode(SectionsPage::url('toggle', $params)) ?>" data-shown="<?= $row['is_shown'] ? 0 : 1 ?>"><?= $row['is_shown'] ? 'Скрыть' : 'Показать' ?></button>
                            <button type="button" class="sx-button sx-button--secondary sx-button--sm" data-sections-post="<?= Html::encode(SectionsPage::url('copy', $params)) ?>">Копировать</button>
                        <?php endif; ?>
                        <a class="sx-button sx-button--secondary sx-button--sm" href="<?= Html::encode(SectionsPage::url('history', $params, true)) ?>" data-sections-window="1">История</a>
                        <?php if ($canAdd && count($rows) > 1) : ?>
                            <span class="sx-sections__move">
                                <button type="button" class="sx-button sx-button--secondary sx-button--sm" data-sections-move="-1" aria-label="Выше: <?= Html::encode($row['name']) ?>"<?= $n === 0 ? ' disabled' : '' ?>><i class="fa fa-chevron-up" aria-hidden="true"></i></button>
                                <button type="button" class="sx-button sx-button--secondary sx-button--sm" data-sections-move="1" aria-label="Ниже: <?= Html::encode($row['name']) ?>"<?= $n === count($rows) - 1 ? ' disabled' : '' ?>><i class="fa fa-chevron-down" aria-hidden="true"></i></button>
                            </span>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ol>
        <?php if (count($rows) > 1) : ?>
            <div class="sx-sections__foot"><a href="<?= Html::encode(SectionsPage::url('orders', ['tree' => $treeId], true)) ?>" data-sections-window="1">Как секции стояли раньше</a></div>
        <?php endif; ?>
        <?php BackendSurfaceWidget::end(); ?>
    <?php endif; ?>
</div>
