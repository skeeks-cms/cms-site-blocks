<?php
namespace skeeks\siteblocks\template;

final class CheckResult
{
    /**
     * @param list<Issue> $issues
     * @param list<string> $uses поля, названные в шаблоне и фрагментах: источник грузит только их
     */
    public function __construct(public readonly array $issues, public readonly array $uses = []) {}

    public function ok(): bool
    {
        return $this->issues === [];
    }
}
