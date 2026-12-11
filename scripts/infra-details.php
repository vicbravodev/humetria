<?php

declare(strict_types=1);

/*
 * Fails when a text names the address of a server or the endpoint of an account in Cloudflare R2. The repository is
 * public, and what enters Git stays in its history: the docs point to where the value lives (the IP that Dokploy shows,
 * the endpoint in Cloudflare → R2) instead of copying it. tests.yml runs it on the lines each pull request adds.
 *
 * Usage:
 *   git diff -U0 HEAD^1 HEAD | php scripts/infra-details.php --diff   the lines a change adds
 *   php scripts/infra-details.php file...                             whole files
 *   php scripts/infra-details.php < text                              a text
 *
 * An address counts when it is of the public internet (not private, reserved or of the documentation ranges), outside
 * the edges of Cloudflare and off the list of known ones below. A version such as Chrome/124.0.0.0 and a numeral such as
 * 5.3.3.2.2 are not addresses.
 */

// The edges of Cloudflare (config/trustedproxy.php): the job that runs this script checks out scripts/ alone.
const CLOUDFLARE = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
];

// Values shaped like an address that are no server of the project, each with its reason.
const KNOWN = [
    '93.184.215.14' => 'example.com, the host the tests of outgoing requests resolve',
    '201.141.1.1' => 'a made-up address in Mexico, for the tests of where a sign-in came from',
    '128.0.0.0' => 'the first address after a range, in a comment of a test',
    '3.1.3.7' => 'a section of OpenID Connect Core',
    '2.7.1.8' => 'a rule of the RMF (SAT), in the CFDI research',
    '2.7.5.3' => 'a rule of the RMF (SAT), in the CFDI research',
    '3.3.1.3' => 'a rule of the RMF (SAT), in the CFDI research',
    '3.3.1.7' => 'a rule of the RMF (SAT), in the CFDI research',
    '3.3.1.10' => 'a rule of the RMF (SAT), in the CFDI research',
];

const ADDRESS = '~(?<![\w.])(\d{1,3}(?:\.\d{1,3}){3})(?!\.?\d)~';
const ACCOUNT_ENDPOINT = '~\b(?:pub-)?[0-9a-f]{32}\.r2\.(?:cloudflarestorage\.com|dev)\b~i';

function insideRange(string $address, string $range): bool
{
    [$network, $bits] = explode('/', $range);
    $mask = -1 << (32 - (int) $bits);

    return (ip2long($address) & $mask) === (ip2long($network) & $mask);
}

function isServerAddress(string $address, string $before): bool
{
    if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) === false) {
        return false;
    }

    // A version after the name of a product: Chrome/124.0.0.0.
    if (preg_match('~[A-Za-z]/$~', $before) === 1) {
        return false;
    }

    if (array_key_exists($address, KNOWN)) {
        return false;
    }

    foreach (CLOUDFLARE as $range) {
        if (insideRange($address, $range)) {
            return false;
        }
    }

    return true;
}

/**
 * The addresses and endpoints a line names.
 *
 * @return list<string>
 */
function detailsIn(string $line): array
{
    $found = [];

    if (preg_match_all(ADDRESS, $line, $matches, PREG_OFFSET_CAPTURE) > 0) {
        foreach ($matches[1] as [$address, $offset]) {
            if (isServerAddress($address, substr($line, 0, $offset))) {
                $found[] = $address;
            }
        }
    }

    if (preg_match_all(ACCOUNT_ENDPOINT, $line, $matches) > 0) {
        $found = [...$found, ...$matches[0]];
    }

    return $found;
}

/**
 * Each finding as "where: value".
 *
 * @param  list<string>  $lines
 * @return list<string>
 */
function findingsIn(array $lines, string $name, bool $diff): array
{
    $findings = [];
    $file = $name;
    $number = 0;

    foreach ($lines as $line) {
        $number++;

        if ($diff) {
            if (str_starts_with($line, '+++ ')) {
                $file = preg_replace('~^\+\+\+ (b/)?~', '', $line) ?? $line;

                continue;
            }

            if (! str_starts_with($line, '+')) {
                continue;
            }
        }

        foreach (detailsIn($line) as $detail) {
            $findings[] = ($diff ? $file : "{$name}:{$number}").": {$detail}";
        }
    }

    return $findings;
}

$arguments = array_slice($argv ?? [], 1);
$diff = in_array('--diff', $arguments, true);
$files = array_values(array_filter($arguments, fn (string $argument): bool => $argument !== '--diff'));
$findings = [];

if ($files === []) {
    $findings = findingsIn(explode("\n", (string) stream_get_contents(STDIN)), 'line', $diff);
}

foreach ($files as $file) {
    $contents = is_file($file) ? (string) file_get_contents($file) : '';

    // A picture, a font or a video is no text.
    if (! str_contains($contents, "\0")) {
        $findings = [...$findings, ...findingsIn(explode("\n", $contents), $file, false)];
    }
}

if ($findings === []) {
    exit(0);
}

echo implode("\n", $findings)."\n";
echo "The address of a server or the endpoint of an account does not enter Git (CLAUDE.md, Seguridad): point to where it lives.\n";
exit(1);
