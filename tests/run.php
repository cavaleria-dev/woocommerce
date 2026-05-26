<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/TestCase.php';

$testFiles = glob(__DIR__ . '/*Test.php') ?: [];
sort($testFiles);

$failures = 0;
$assertions = 0;

foreach ($testFiles as $file) {
    require_once $file;
}

foreach (get_declared_classes() as $className) {
    if (!str_starts_with($className, 'WcMs\\Tests\\') || !str_ends_with($className, 'Test')) {
        continue;
    }

    $test = new $className();
    foreach (get_class_methods($test) as $method) {
        if (!str_starts_with($method, 'test')) {
            continue;
        }

        try {
            $test->setUp();
            $test->{$method}();
            $assertions += $test->assertionCount();
            echo ".";
        } catch (Throwable $exception) {
            $failures++;
            echo "F\n";
            echo $className . '::' . $method . "\n";
            echo get_class($exception) . ': ' . $exception->getMessage() . "\n";
            echo $exception->getFile() . ':' . $exception->getLine() . "\n";
        } finally {
            $test->tearDown();
        }
    }
}

echo "\nAssertions: {$assertions}; Failures: {$failures}\n";
exit($failures === 0 ? 0 : 1);
