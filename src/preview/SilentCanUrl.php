<?php
namespace skeeks\siteblocks\preview;

use skeeks\cms\seo\vendor\CanUrl;
use yii\base\Event;

/**
 * Канонический адрес в предпросмотре: ни тега, ни переадресации — она потеряла бы подпись. Сам объект остаётся: списки с отборами называют ему свои
 * параметры, и с false вместо него каталог магазина падал бы.
 */
final class SilentCanUrl extends CanUrl
{
    public $is_redirrect = false;

    public function event_end_page(Event $event) {}

    public function event_after_request(Event $event) {}
}
