<?php

declare(strict_types=1);

use App\Modules\Organization\Support\MexicanIds;

mutates(MexicanIds::class);

// The hypothetical CURP of Wikipedia and python-stdnum's tests (Gloria Hernández García, Veracruz, 1956): its check digit
// was not computed here, so it checks the algorithm, not only itself.
const MEXICAN_IDS_PUBLISHED_CURP = 'HEGG560427MVZRRL04';

it('accepts a CURP of the RENAPO format with its check digit', function (string $curp): void {
    expect(MexicanIds::validCurp($curp))->toBeTrue();
})->with([MEXICAN_IDS_PUBLISHED_CURP, 'GODE561231HDFRRN00', 'PEXA010101XNLRRNA7', 'MAGA850704MNERRN06']);

it('refuses a CURP that is not one', function (string $curp): void {
    expect(MexicanIds::validCurp($curp))->toBeFalse();
})->with([
    'one short' => 'HEGG560427MVZRRL0',
    'one long' => 'HEGG560427MVZRRL045',
    'unknown state' => 'HEGG560427MXXRRL04',
    'wrong check digit' => 'HEGG560427MVZRRL05',
    'no such sex' => 'HEGG560427AVZRRL04',
    'month 13' => 'HEGG561327MVZRRL04',
    'April 31' => 'HEGG560431MVZRRL04',
    'a vowel among the consonants' => 'HEGG560427MVZRAL04',
    'lowercase' => 'hegg560427mvzrrl04',
    'a line break after it' => "HEGG560427MVZRRL04\n",
    'empty' => '',
]);

it('accepts the RFC of a natural person', function (string $rfc): void {
    expect(MexicanIds::validRfc($rfc))->toBeTrue();
})->with(['HEGG560427AB1', 'MUÑO800229XY9', 'R&DA000101ZZZ']);

it('refuses an RFC that is not of a natural person', function (string $rfc): void {
    expect(MexicanIds::validRfc($rfc))->toBeFalse();
})->with([
    'of a company (12 characters)' => 'HEG560427AB1',
    'one long' => 'HEGG560427AB12',
    'month 13' => 'HEGG561327AB1',
    'February 30' => 'HEGG560230AB1',
    'a digit among the letters' => 'HEG1560427AB1',
    'a sign in the homoclave' => 'HEGG560427A-1',
    'a line break after it' => "HEGG560427AB1\n",
    'empty' => '',
]);

it('accepts an NSS of 11 digits whose last one checks the other ten', function (string $nss): void {
    expect(MexicanIds::validNss($nss))->toBeTrue();
})->with(['12345678903', '09876543217']);

it('refuses an NSS that does not check', function (string $nss): void {
    expect(MexicanIds::validNss($nss))->toBeFalse();
})->with([
    'wrong check digit' => '12345678904',
    'ten digits' => '1234567890',
    'twelve digits' => '123456789030',
    'a letter' => '1234567890A',
    'a line break after it' => "12345678903\n",
    'empty' => '',
]);

it('reads the sex from the eleventh character of the CURP', function (string $curp, string $gender): void {
    expect(MexicanIds::genderFromCurp($curp))->toBe($gender);
})->with([
    'H' => ['GODE561231HDFRRN00', 'male'],
    'M' => [MEXICAN_IDS_PUBLISHED_CURP, 'female'],
    'X' => ['PEXA010101XNLRRNA7', 'other'],
]);

it('reads no sex from what is not a CURP', function (): void {
    expect(MexicanIds::genderFromCurp('HEGG56'))->toBeNull()
        ->and(MexicanIds::genderFromCurp('HEGG560427AVZRRL04'))->toBeNull();
});
