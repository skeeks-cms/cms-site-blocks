<?php
/**
 * Окно секции: новая или правка той, что на сайте.
 *
 * @var $this yii\web\View
 * @var $tree skeeks\cms\models\CmsTree
 * @var $section skeeks\siteblocks\models\CmsSiteSection|null
 * @var $version skeeks\siteblocks\models\CmsSiteSectionVersion
 * @var $canScript bool
 */
use skeeks\siteblocks\admin\SectionsPage;
use skeeks\siteblocks\assets\SectionsAsset;
use skeeks\siteblocks\section\SectionStore;
use skeeks\widget\codemirror\CodemirrorWidget;
use yii\helpers\Html;

SectionsAsset::register($this);
$this->title = $section ? $version->name : 'Новая секция';
$date = fn (?string $moment) => $moment === null ? '' : str_replace(' ', 'T', $moment);
$js = (string) $version->js;
$modes = ['html' => ['HTML', 'htmlmixed', ['mode' => 'text/html']], 'css' => ['Стили (CSS)', 'htmlmixed', ['mode' => 'text/css']], 'js' => ['Скрипт (JavaScript)', 'javascript', ['mode' => 'text/javascript'] + ($canScript ? [] : ['readOnly' => true])]];
$hints = ['html' => 'Каждый открытый тег должен быть закрыт: иначе секция сломает соседние. Проверка подскажет строку.', 'css' => $section ? "Чтобы стили касались только этой секции, начинайте их с [data-part=\"{$section->code}\"]." : 'Стили только этой секции.',
    'js' => $canScript ? 'Выполняется один раз, когда секция есть на странице.' : 'Менять скрипты можно только с отдельным правом, его выдаёт администратор. Остальное в секции можно править.'];
?>
<form id="sx-section-form" class="sx-section-form" method="post" novalidate action="<?= Html::encode(SectionsPage::url('save', ['tree' => $tree->id] + ($section ? ['id' => $section->id] : []))) ?>">
    <h1 class="sx-section-form__title"><?= $section ? 'Секция «'.Html::encode($version->name).'»' : 'Новая секция' ?></h1>
    <p class="sx-sections__muted">Страница «<?= Html::encode($tree->name) ?>»<?= $section ? '. Последняя правка: '.Html::encode(SectionsPage::who($version)) : '' ?></p>
    <div class="sx-section-form__alert" data-section-alert hidden role="alert"></div>
    <input type="hidden" name="revision" value="<?= $section ? Html::encode(SectionStore::revision($version)) : '' ?>">

    <div class="sx-section-form__grid">
        <label class="sx-section-form__field sx-section-form__field--wide">
            <span>Название</span>
            <input class="form-control" type="text" name="name" maxlength="255" value="<?= Html::encode($version->name) ?>" placeholder="Первый экран" autocomplete="off">
            <small>Видно только здесь, в списке секций.</small>
        </label>
        <?php if ($section) : ?>
            <div class="sx-section-form__field">
                <span>Код</span>
                <output class="sx-section-form__code">#<?= Html::encode($section->code) ?></output>
                <small>Ссылка на это место страницы. Не меняется.</small>
            </div>
        <?php else : ?>
            <label class="sx-section-form__field">
                <span>Код</span>
                <input class="form-control" type="text" name="code" maxlength="30" placeholder="price" autocomplete="off" spellcheck="false">
                <small>Латиница, цифры и дефис: ссылка на это место. Пусто — выдадим сами.</small>
            </label>
        <?php endif; ?>
        <div class="sx-section-form__field">
            <span>Показ</span>
            <label class="sx-section-form__check"><input type="checkbox" name="is_shown" value="1"<?= $version->is_shown ? ' checked' : '' ?>> Показывать на сайте</label>
        </div>
        <label class="sx-section-form__field">
            <span>Показывать с</span>
            <input class="form-control" type="datetime-local" name="from" value="<?= Html::encode($date($version->show_from)) ?>">
            <small>Пусто — сразу.</small>
        </label>
        <label class="sx-section-form__field">
            <span>Показывать до</span>
            <input class="form-control" type="datetime-local" name="until" value="<?= Html::encode($date($version->show_until)) ?>">
            <small>В этот момент секция исчезнет. Пусто — без срока.</small>
        </label>
        <label class="sx-section-form__field sx-section-form__field--full">
            <span>Вопрос посетителя</span>
            <input class="form-control" type="text" name="question" maxlength="200" value="<?= Html::encode($version->question) ?>" placeholder="Сколько это стоит?" autocomplete="off">
            <small>На какой вопрос отвечает секция. Необязательно, от 8 до 200 знаков.</small>
        </label>
    </div>

    <div class="sx-section-form__tabs" role="tablist">
        <?php foreach ($modes as $name => [$title]) : ?>
            <button type="button" role="tab" id="sx-tab-<?= $name ?>" aria-controls="sx-pane-<?= $name ?>" aria-selected="<?= $name === 'html' ? 'true' : 'false' ?>" data-section-tab="<?= $name ?>"><?= Html::encode($title) ?><?= $name !== 'html' && trim((string) $version->$name) !== '' ? ' <i class="sx-section-form__dot" title="Заполнено"></i>' : '' ?></button>
        <?php endforeach; ?>
    </div>
    <?php foreach ($modes as $name => [$title, $preset, $options]) : ?>
        <div id="sx-pane-<?= $name ?>" class="sx-section-form__pane" role="tabpanel" aria-labelledby="sx-tab-<?= $name ?>"<?= $name === 'html' ? '' : ' hidden' ?>>
            <p class="sx-sections__muted"><?= Html::encode($hints[$name]) ?></p>
            <?= CodemirrorWidget::widget(['name' => $name === 'js' && !$canScript ? '' : $name, 'value' => (string) $version->$name, 'preset' => $preset, 'clientOptions' => $options + ['lineWrapping' => true, 'lineNumbers' => true, 'viewportMargin' => 50], 'options' => ['id' => "sx-section-$name", 'rows' => 16, 'aria-label' => $title, 'class' => 'form-control']]) ?>
        </div>
    <?php endforeach; ?>

    <div class="sx-section-form__warnings" data-section-warnings hidden></div>
    <div class="sx-section-form__buttons">
        <button type="submit" class="sx-button sx-button--primary" value="save">Сохранить</button>
        <button type="submit" class="sx-button sx-button--secondary" value="apply">Сохранить и остаться</button>
        <?php if ($section) : ?><a class="sx-button sx-button--secondary" href="<?= Html::encode(SectionsPage::url('history', ['tree' => $tree->id, 'id' => $section->id], true)) ?>" data-sections-window="1">История</a><?php endif; ?>
    </div>
</form>
