<?php
namespace skeeks\siteblocks\template;

final class CheckResult
{
    /**
     * @param list<Issue> $issues
     * @param list<string> $uses поля, названные в шаблоне и фрагментах: источник грузит только их
     * @param list<string> $fragments фрагменты, до которых доходит шаблон, в том числе через другие фрагменты
     * @param bool $parsed false — шаблон не разобран, поля неизвестны
     */
    public function __construct(public readonly array $issues, public readonly array $uses = [], public readonly array $fragments = [], public readonly bool $parsed = true) {}

    public function ok(): bool
    {
        return $this->issues === [];
    }
}
