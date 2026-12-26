<?php
namespace skeeks\siteblocks\template\liquid\element;

final class CartButtonTag extends ElementTag
{
    public const RECORD = 'product';

    public static function tagName(): string
    {
        return 'cart_button';
    }
}
