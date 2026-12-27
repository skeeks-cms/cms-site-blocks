<?php
/**
 * История секции: что было на сайте и как вернуть.
 *
 * @var $this yii\web\View
 * @var $tree skeeks\cms\models\CmsTree
 * @var $section skeeks\siteblocks\models\CmsSiteSection
 * @var $versions skeeks\siteblocks\models\CmsSiteSectionVersion[]
 */
use skeeks\cms\backend\widgets\BackendSurfaceWidget;
use skeeks\siteblocks\admin\SectionsPage;
use skeeks\siteblocks\assets\SectionsAsset;
use skeeks\siteblocks\changes\Diff;
use skeeks\siteblocks\section\SectionStore;
use yii\helpers\Html;

SectionsAsset::register($this);
$now = $section->currentVersion;
$this->title = 'История: '.$now->name;
$url = SectionsPage::url('restore', ['tree' => $tree->id, 'id' => $section->id]);
$titles = ['name' => 'Название', 'question' => 'Вопрос посетителя', 'is_shown' => 'Показ', 'show_from' => 'Показывать с', 'show_until' => 'Показывать до', 'html' => 'HTML', 'css' => 'Стили', 'js' => 'Скрипт'];
$say = fn (string $name, mixed $value) => $name === 'is_shown' ? ($value ? 'на сайте' : 'скрыта') : ((string) $value === '' ? 'пусто' : (string) $value);
?>
<div class="sx-sections" data-revision="<?= Html::encode(SectionStore::revision($now)) ?>">
    <?php BackendSurfaceWidget::begin(['title' => "История секции «{$now->name}»", 'hint' => 'Новые сверху. Вернуть можно любую редакцию: нынешняя останется здесь же.', 'headerBordered' => true, 'bodyFlush' => true]); ?>
    <ol class="sx-sections__list sx-sections__list--history">
        <?php foreach ($versions as $i => $version) :
            $isNow = (int) $version->id === (int) $now->id;
            $was = isset($versions[$i + 1]) ? $versions[$i + 1]->content() : null;
            $content = $version->content();
            $changed = $was ? array_keys(array_filter($titles, fn ($title, $name) => (string) $was[$name] !== (string) $content[$name], ARRAY_FILTER_USE_BOTH)) : [];
            ?>
            <li class="sx-sections__row">
                <div class="sx-sections__main">
                    <div><b><?= Html::encode(SectionsPage::who($version)) ?></b> <?php if ($isNow) : ?><span class="sx-status sx-status--success">Сейчас на сайте</span><?php endif; ?></div>
                    <div class="sx-sections__meta">
                        <span>Редакция <?= (int) $version->version ?></span>
                        <span><?= $was ? ($changed ? 'Изменено: '.Html::encode(implode(', ', array_map(fn ($name) => $name === 'html' ? 'HTML' : mb_strtolower($titles[$name], 'UTF-8'), $changed))) : 'Без отличий') : 'Самая ранняя из показанных' ?></span>
                        <?php if ($version->note !== '') : ?><span><?= Html::encode($version->note) ?></span><?php endif; ?>
                    </div>
                    <details class="sx-sections__details">
                        <summary><?= $was && $changed ? 'Что изменилось' : 'Посмотреть HTML' ?></summary>
                        <?php if ($was && $changed) : ?>
                            <?php foreach ($changed as $name) :
                                $diff = Diff::short($say($name, $was[$name]), $say($name, $content[$name])); ?>
                                <p class="sx-sections__muted"><?= Html::encode($titles[$name]) ?><?= in_array($name, ['html', 'css', 'js'], true) ? ', строка '.$diff['line'] : '' ?></p>
                                <?php foreach (array_combine(['was', 'now'], SectionsPage::marked($diff['before'], $diff['after'])) as $side => [$start, $piece, $end]) :
                                    if ($start.$piece.$end === '') { continue; } ?>
                                    <div class="sx-sections__diff sx-sections__diff--<?= $side ?>"><b><?= $side === 'was' ? 'Было' : 'Стало' ?></b><code><?= Html::encode($start) ?><?= $piece === '' ? '' : '<mark>'.Html::encode($piece).'</mark>' ?><?= Html::encode($end) ?></code></div>
                                <?php endforeach; ?>
                                <?php if (!empty($diff['cut'])) : ?><p class="sx-sections__muted">Показано начало изменения.</p><?php endif; ?>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <div class="sx-sections__diff"><code><?= Html::encode(mb_substr($content['html'], 0, 4000)) ?><?= mb_strlen($content['html']) > 4000 ? "\n…" : '' ?></code></div>
                        <?php endif; ?>
                    </details>
                </div>
                <?php if (!$isNow && SectionStore::isEnabled()) : ?>
                    <div class="sx-sections__actions"><button type="button" class="sx-button sx-button--secondary sx-button--sm" data-sections-restore="<?= Html::encode($url) ?>" data-field="version" data-value="<?= (int) $version->version ?>" data-title="Вернуть редакцию <?= (int) $version->version ?>?"
                        data-text="<?= Html::encode($i > array_search((int) $now->id, array_map(fn ($one) => (int) $one->id, $versions), true) ? 'Правки, сделанные после неё, с сайта уйдут, но останутся в истории.' : 'Нынешняя останется в истории.') ?>">Вернуть</button></div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
    <?php BackendSurfaceWidget::end(); ?>
</div>
