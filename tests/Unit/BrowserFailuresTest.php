<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * A browser shard of the CI that fails runs again only the tests that failed, now with a Playwright trace (tests.yml).
 * scripts/browser-failures.php reads them from the shard's JUnit report and prints the arguments of `artisan test`, one
 * per line: the files, then a --filter with each test's name, its datasets included.
 */

/** @return list<string> the lines the script printed for a JUnit report with these testcases */
function browserFailures(?string $cases, string ...$options): array
{
    $path = sys_get_temp_dir().'/browser-failures-'.bin2hex(random_bytes(4)).'.xml';

    if ($cases !== null) {
        file_put_contents($path, '<?xml version="1.0" encoding="UTF-8"?><testsuites><testsuite name="">'.$cases.'</testsuite></testsuites>');
    }

    $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/scripts/browser-failures.php', $path, ...$options]);
    $process->mustRun();

    return array_values(array_filter(explode("\n", $process->getOutput()), fn (string $line): bool => $line !== ''));
}

/** A testcase as Pest writes it in the JUnit report. */
function browserCase(string $file, string $name, string $inside = ''): string
{
    $name = htmlspecialchars($name, ENT_QUOTES);

    return sprintf('<testcase name="%2$s" file="%1$s::%2$s" class="X">%3$s</testcase>', $file, $name, $inside);
}

it('prints the files and a filter of the tests that failed or broke, each once', function (): void {
    $cases = browserCase('tests/Browser/PhoneInputTest.php', 'it starts on Mexico, with its flag (and code) with data set "dataset "light, desktop""', '<failure>no</failure>')
        .browserCase('tests/Browser/PhoneInputTest.php', 'it starts on Mexico, with its flag (and code) with data set "dataset "dark, desktop""', '<failure>no</failure>')
        .browserCase('tests/Browser/PhoneInputTest.php', 'it reads a pasted number')
        .browserCase('tests/Browser/PagesTest.php', 'it renders the landing page.', '<error>Timeout</error>');

    expect(browserFailures($cases))->toBe([
        'tests/Browser/PhoneInputTest.php',
        'tests/Browser/PagesTest.php',
        '--filter=it starts on Mexico, with its flag \(and code\)|it renders the landing page\.',
    ]);
});

it('prints nothing when no test failed or the report is missing', function (?string $cases): void {
    expect(browserFailures($cases))->toBe([]);
})->with([
    'all passed' => [browserCase('tests/Browser/PagesTest.php', 'it renders the landing page')],
    'no report' => [null],
]);

it('names each test that failed, once and without its dataset, for the log of the repetition', function (): void {
    $cases = browserCase('tests/Browser/PhoneInputTest.php', 'it starts on Mexico with data set "dataset "light, desktop""', '<failure>no</failure>')
        .browserCase('tests/Browser/PhoneInputTest.php', 'it starts on Mexico with data set "dataset "dark, desktop""', '<failure>no</failure>')
        .browserCase('tests/Browser/PagesTest.php', 'it renders the landing page.', '<error>Timeout</error>')
        .browserCase('tests/Browser/PagesTest.php', 'it passes');

    expect(browserFailures($cases, '--names'))->toBe(['it starts on Mexico', 'it renders the landing page.'])
        ->and(browserFailures(null, '--names'))->toBe([]);
});
