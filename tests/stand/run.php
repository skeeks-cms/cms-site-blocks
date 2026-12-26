<?php
// php run.php show,attack,cache,load — набор на стенде; SX_ONLY — отдельные испытания. Порядок наборов не важен: у каждого свой сайт.
require __DIR__.'/boot.php';
foreach (explode(',', $argv[1] ?? 'show,attack,cache,load') as $suite) {
    Fixture::make();
    require __DIR__."/$suite.php";
}
finish();
