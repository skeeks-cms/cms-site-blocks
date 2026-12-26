<?php
namespace skeeks\siteblocks\template\liquid;

use Keepsuit\Liquid\Nodes\Node;
use Keepsuit\Liquid\Render\RenderContext;

/**
 * Стоит первым в каждом теле шаблона и списывает его цену до выполнения.
 * Сам движок меряет готовый результат только в конце, когда память уже занята.
 */
final class GuardNode extends Node
{
    public function __construct(private readonly int $steps, private readonly int $bytes) {}

    public function render(RenderContext $context): string
    {
        $budget = Scope::of($context)->budget;
        $budget->steps($this->steps);
        $budget->bytes($this->bytes);

        return '';
    }
}
