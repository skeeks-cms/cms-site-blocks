<?php
// php run.php show,attack,links,current,fragments,cache,load — набор на стенде; SX_ONLY — отдельные испытания. Порядок наборов не важен: у каждого свой сайт.
require __DIR__.'/boot.php';
foreach (explode(',', $argv[1] ?? 'show,attack,links,current,fragments,cache,load') as $suite) {
    Fixture::make();
    require __DIR__."/$suite.php";
}
finish();
