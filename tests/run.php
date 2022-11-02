<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/autoload.php';
require_once __DIR__ . '/TestRunner.php';
require_once __DIR__ . '/HmacAndIdempotencyTest.php';
require_once __DIR__ . '/ReconciliationIntegrationTest.php';

$runner = new TestRunner();
registerHmacAndIdempotencyTests($runner);
registerReconciliationIntegrationTests($runner);
$runner->summary();
