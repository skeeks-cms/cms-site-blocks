<?php
namespace skeeks\siteblocks;

use skeeks\siteblocks\cache\DataTags;
use yii\base\BootstrapInterface;

/** Следит за сохранением записей, из которых собраны блоки: и на сайте, и в консоли. */
final class Bootstrap implements BootstrapInterface
{
    public function bootstrap($app): void
    {
        DataTags::subscribe();
    }
}
