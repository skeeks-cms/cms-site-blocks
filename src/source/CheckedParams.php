<?php
namespace skeeks\siteblocks\source;

use skeeks\siteblocks\BlockError;

/** Источник, чьи параметры до публикации сверяются с данными сайта, а не только с записью. */
interface CheckedParams
{
    /**
     * @return list<array{0: string, 1: string}> советы: код и текст; публикации они не мешают
     * @throws BlockError с такими параметрами блок публиковать нельзя
     */
    public function check(array $params, SourceContext $context): array;
}
