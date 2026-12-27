<?php
namespace skeeks\siteblocks;

use skeeks\siteblocks\cache\DataTags;
use skeeks\siteblocks\preview\PagePreview;
use skeeks\siteblocks\theme\PageEnd;
use yii\base\BootstrapInterface;
use yii\web\Application;

/** Следит за сохранением записей, из которых собраны блоки: и на сайте, и в консоли. На сайте — ещё и за ссылкой просмотра черновиков. */
final class Bootstrap implements BootstrapInterface
{
    public function bootstrap($app): void
    {
        DataTags::subscribe();
        if ($app instanceof Application) {
            PagePreview::watch($app);
            PageEnd::watch($app);
        }
    }
}
