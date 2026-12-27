<?php
/**
 * Страница раздела из секций: на всю ширину, без обвязки темы, как «HTML контент».
 *
 * @var $this yii\web\View
 * @var $model \skeeks\cms\models\CmsTree
 */
?>
<?= \Yii::$app->get('siteBlocks')->sectionsPage($model); ?>
