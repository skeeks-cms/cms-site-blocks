<?php
require __DIR__.'/lib.php';
foreach (explode(',', getenv('SX_SUITE') ?: 'safety,checker,limits,cases,html,parts') as $suite) {
    is_file(__DIR__."/$suite.php") and require __DIR__."/$suite.php";
}
finish();
