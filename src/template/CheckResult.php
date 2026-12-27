<?php
namespace skeeks\siteblocks\template;

final class CheckResult
{
    /**
     * @param list<Issue> $issues
     * @param list<string> $uses поля, названные в шаблоне и фрагментах: источник грузит только их
     * @param list<string> $fragments фрагменты, до которых доходит шаблон, в том числе через другие фрагменты
     * @param bool $parsed false — шаблон не разобран, поля неизвестны
     * @param list<string> $parts готовые части страницы, стоящие в шаблоне
     * @param list<string> $raw поля, которые шаблон выводит функцией raw
     * @param list<string> $samples шаблон страницы без данных, по одной ветви на условие: по ним видно незакрытые теги
     * @param array<string, list<array<string, string>>> $partArgs часть => её параметры в каждом месте, где она стоит
     */
    public function __construct(public readonly array $issues, public readonly array $uses = [], public readonly array $fragments = [], public readonly bool $parsed = true,
        public readonly array $parts = [], public readonly array $raw = [], public readonly array $samples = [], public readonly array $partArgs = []) {}

    public function ok(): bool
    {
        return $this->issues === [];
    }
}
