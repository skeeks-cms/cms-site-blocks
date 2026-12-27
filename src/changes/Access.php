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

    /** Права ключа, с которым пришёл этот запрос к API. Без ключа — админка и консоль: их права проверены раньше. */
    public static function current(): self
    {
        $token = self::token();

        return new self(fn (string $right) => !$token || $token->hasScope($right));
    }

    /** Пришёл ли запрос с ключом API. */
    public static function hasKey(): bool
    {
        return self::token() !== null;
    }

    private static function token(): ?object
    {
        $mcp = \Yii::$app->has('cmsMcp') ? \Yii::$app->get('cmsMcp', false) : null;

        return $mcp instanceof \skeeks\cms\mcp\McpComponent ? $mcp->getCurrentAccessToken() : null;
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
