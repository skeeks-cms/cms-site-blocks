<?php
namespace skeeks\siteblocks\changes;

use yii\web\ForbiddenHttpException;

/** Права того, кто меняет набор: набор их не расширяет, на каждый предмет нужно право самого предмета. */
final class Access
{
    /** @param \Closure(string): bool $has право, например cms.tree.write */
    public function __construct(private readonly \Closure $has) {}

    public static function full(): self
    {
        return new self(fn () => true);
    }

    public function has(string $right): bool
    {
        return ($this->has)($right);
    }

    public function assert(string $right, string $what): void
    {
        if (!$this->has($right)) {
            throw new ForbiddenHttpException("Нет права $right: $what. Ничего не изменено.");
        }
    }
}
