<?php

declare(strict_types=1);

/*
 * The browser tests a CI shard failed, read from its JUnit report (`--log-junit`), as the arguments of `artisan test`, one
 * per line: the files, then a --filter with each test's name (all its datasets run again). tests.yml runs them a second
 * time with a Playwright trace (BROWSER_TRACE=1): a trace on every test made the shards slow and their tests time out.
 * A missing report or one without failures prints nothing.
 *
 * Usage: php scripts/browser-failures.php junit-browser-1.xml
 */

$report = $argv[1] ?? '';
$xml = is_file($report) ? simplexml_load_file($report) : false;
$files = [];
$names = [];

foreach ($xml === false ? [] : ($xml->xpath('//testcase[failure or error]') ?: []) as $case) {
    [$file] = explode('::', (string) $case['file'], 2);
    $files[$file] = $file;
    $name = (string) preg_replace('/ with data set .*$/s', '', (string) $case['name']);
    $names[$name] = preg_quote($name, '/');
}

if ($names !== []) {
    echo implode("\n", [...array_values($files), '--filter='.implode('|', $names)]), "\n";
}
