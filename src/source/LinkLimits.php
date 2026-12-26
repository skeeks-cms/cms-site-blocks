<?php
namespace skeeks\siteblocks\source;

/** Сколько связанных записей можно загрузить: предел действует до запроса, а не после. */
final class LinkLimits
{
    private int $taken = 0;

    public function __construct(public readonly int $perField, private readonly int $limit, private readonly ?self $page = null) {}

    /** @return int сколько из $wanted разрешено */
    public function take(int $wanted): int
    {
        $granted = min($wanted, max(0, $this->limit - $this->taken));
        if ($this->page) {
            $granted = $this->page->take($granted);
        }
        $this->taken += $granted;

        return $granted;
    }

    /** Предел страницы исчерпан: блок неполный не сам по себе, а из-за соседей. */
    public function pageIsFull(): bool
    {
        return $this->page !== null && $this->page->taken >= $this->page->limit;
    }
}
