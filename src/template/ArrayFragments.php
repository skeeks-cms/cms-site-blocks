<?php
namespace skeeks\siteblocks\template;

final class ArrayFragments implements FragmentSource
{
    /** @var array<string, Template> */
    private array $items = [];

    public function __construct(Template ...$templates)
    {
        foreach ($templates as $template) {
            $this->items[$template->code] = $template;
        }
    }

    public function find(string $code): ?Template
    {
        return $this->items[$code] ?? null;
    }
}
