<?php
// php run.php show,attack,cache,load — набор на стенде; SX_ONLY — отдельные испытания.
require __DIR__.'/boot.php';
foreach (explode(',', $argv[1] ?? 'show,attack,cache,load') as $suite) {
    require __DIR__."/$suite.php";
}
finish();
