<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';
require_once __DIR__ . '/TestRunner.php';
require_once __DIR__ . '/HmacAndIdempotencyTest.php';

$runner = new TestRunner();
registerHmacAndIdempotencyTests($runner);
$runner->summary();
