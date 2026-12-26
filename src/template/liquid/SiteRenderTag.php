<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Render\RenderContext;
use Keepsuit\Liquid\Tags\RenderTag;

/** {% render %} с отметкой: стили фрагмента нужны странице, только если он действительно выведен. */
final class SiteRenderTag extends RenderTag
{
    public function render(RenderContext $context): string
    {
        if (is_string($this->templateNameExpression)) {
            Scope::of($context)->fragments[$this->templateNameExpression] = true;
        }

        return parent::render($context);
    }
}
