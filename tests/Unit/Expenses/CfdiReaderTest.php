<?php

declare(strict_types=1);

use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Support\CfdiReader;
use Tests\TestCase;

uses(TestCase::class);

mutates(CfdiReader::class);

function cfdiFixture(string $name): string
{
    return (string) file_get_contents(dirname(__DIR__, 2)."/Fixtures/expenses/{$name}.xml");
}

/** The reason a document is refused with, or null when it reads. */
function cfdiRefusal(string $xml): ?string
{
    try {
        CfdiReader::read($xml);
    } catch (UnreadableCfdi $refused) {
        return $refused->reason;
    }

    return null;
}

it('reads a stamped CFDI 4.0 of income', function (): void {
    $facts = CfdiReader::read(cfdiFixture('cfdi40-income'));

    expect($facts->uuid)->toBe('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')
        ->and($facts->issuerRfc)->toBe('AAA010101AAA')
        ->and($facts->receiverRfc)->toBe('XAXX010101000')
        ->and($facts->totalCents)->toBe(1040320)
        ->and($facts->issuedOn->toDateString())->toBe('2026-11-20')
        ->and($facts->issuedOn->format('H:i:s'))->toBe('00:00:00')
        ->and($facts->concepts)->toBe([['key' => '90111800', 'amount' => 7_968_280_000], ['key' => '90101501', 'amount' => 1_000_000_000]]);
});

it('reads a stamped CFDI 3.3 of income', function (): void {
    $facts = CfdiReader::read(cfdiFixture('cfdi33-income'));

    expect($facts->uuid)->toBe('0A1B2C3D-4E5F-4A6B-8C7D-9E0F1A2B3C4D')
        ->and($facts->issuerRfc)->toBe('BBB020202BBB')
        ->and($facts->receiverRfc)->toBe('XAXX010101000')
        ->and($facts->totalCents)->toBe(58000)
        ->and($facts->issuedOn->toDateString())->toBe('2021-06-15')
        ->and($facts->concepts)->toBe([['key' => '15101514', 'amount' => 500_000_000]]);
});

it('reads the RFC of a person, with Ñ and &, of 13 characters', function (): void {
    $xml = str_replace(['Rfc="aaa010101aaa"', 'Rfc=" XAXX010101000 "'], ['Rfc="ñ&amp;ab800101a1b"', 'Rfc="&amp;AB010101AA1"'], cfdiFixture('cfdi40-income'));
    $facts = CfdiReader::read($xml);

    expect($facts->issuerRfc)->toBe('Ñ&AB800101A1B')
        ->and($facts->receiverRfc)->toBe('&AB010101AA1');
});

it('reads a total without decimals exactly', function (string $total, int $cents): void {
    $xml = str_replace('Total="10403.2"', "Total=\"{$total}\"", cfdiFixture('cfdi40-income'));

    expect(CfdiReader::read($xml)->totalCents)->toBe($cents);
})->with([['1500', 150000], ['0.01', 1], ['10403.20', 1040320], ['19.99', 1999]]);

it('refuses a total that is not an amount of pesos', function (string $total): void {
    expect(cfdiRefusal(str_replace('Total="10403.2"', "Total=\"{$total}\"", cfdiFixture('cfdi40-income'))))->toBe('not_cfdi');
})->with(['10403.205', '-5.00', '1e3', '']);

it('refuses a CFDI that is not of income', function (): void {
    expect(cfdiRefusal(cfdiFixture('cfdi40-egreso')))->toBe('not_income');
});

it('refuses a CFDI that is not in pesos', function (string $currency): void {
    expect(cfdiRefusal(str_replace('Moneda="MXN"', $currency, cfdiFixture('cfdi40-income'))))->toBe('not_mxn')
        ->and(cfdiRefusal(str_replace('Moneda="MXN"', $currency, cfdiFixture('cfdi33-income'))))->toBe('not_mxn');
})->with(['Moneda="USD"', 'Moneda="mxn"', 'Moneda="XXX"', '']);

it('refuses a CFDI without the stamp of the SAT', function (): void {
    expect(cfdiRefusal(cfdiFixture('cfdi40-unstamped')))->toBe('no_stamp');
});

it('refuses any DOCTYPE before reading, so no entity reaches a file of the server', function (): void {
    expect(cfdiRefusal(cfdiFixture('cfdi40-doctype')))->toBe('doctype')
        ->and(cfdiRefusal(str_replace('<!DOCTYPE', '<!doctype', cfdiFixture('cfdi40-doctype'))))->toBe('doctype');
});

it('refuses a DOCTYPE hidden from the text check by another encoding', function (): void {
    // A CFDI that reads fine but for its DOCTYPE, in UTF-16: its bytes never spell «<!DOCTYPE».
    $withDoctype = preg_replace('/^<\?xml[^>]*>\s*/', '<!DOCTYPE cfdi:Comprobante>', cfdiFixture('cfdi40-income'));
    $utf16 = "\xFF\xFE".mb_convert_encoding((string) $withDoctype, 'UTF-16LE', 'UTF-8');

    expect(stripos($utf16, '<!DOCTYPE'))->toBeFalse();

    expect(cfdiRefusal($utf16))->toBe('doctype');
});

it('refuses a file over 1 MB and reads one of exactly 1 MB', function (): void {
    $xml = cfdiFixture('cfdi40-income');
    $limit = 1024 * 1024;
    $padded = str_replace('</cfdi:Comprobante>', '<!--'.str_repeat('x', $limit - strlen($xml) - 7).'--></cfdi:Comprobante>', $xml);

    expect(strlen($padded))->toBe($limit)
        ->and(CfdiReader::read($padded)->totalCents)->toBe(1040320)
        ->and(cfdiRefusal($padded.' '))->toBe('too_large')
        ->and(cfdiRefusal(str_repeat('<a/>', 512 * 1024)))->toBe('too_large');
});

it('takes the size limit from the config', function (): void {
    config(['expenses.max_xml_kb' => 1]);

    expect(cfdiRefusal(cfdiFixture('cfdi40-income')))->toBe('too_large');
});

it('says the size limit the config sets', function (int $kb, string $message): void {
    config(['expenses.max_xml_kb' => $kb]);

    expect((new UnreadableCfdi('too_large'))->getMessage())->toBe($message);
})->with([[1024, 'El archivo pasa de 1 MB.'], [2048, 'El archivo pasa de 2 MB.'], [512, 'El archivo pasa de 512 KB.']]);

it('refuses what is not a CFDI', function (string $xml): void {
    expect(cfdiRefusal($xml))->toBe('not_cfdi');
})->with([
    'empty' => '',
    'not xml' => 'esto no es una factura',
    'broken xml' => '<cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4"',
    'another root' => '<Comprobante Total="1.00" TipoDeComprobante="I"/>',
    'another namespace' => str_replace('http://www.sat.gob.mx/cfd/4', 'http://example.com/cfd/4', cfdiFixture('cfdi40-income')),
    'no uuid' => str_replace(' UUID="5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b"', '', cfdiFixture('cfdi40-income')),
    'no issuer' => str_replace('Rfc="aaa010101aaa"', '', cfdiFixture('cfdi40-income')),
    'no receiver' => str_replace('Rfc=" XAXX010101000 "', '', cfdiFixture('cfdi40-income')),
    'no date' => str_replace('Fecha="2026-11-20T21:45:10"', '', cfdiFixture('cfdi40-income')),
    'a uuid that is not one' => str_replace('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'not-a-uuid; drop', cfdiFixture('cfdi40-income')),
    'a uuid in braces' => str_replace('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', '{5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b}', cfdiFixture('cfdi40-income')),
    'a uuid without hyphens' => str_replace('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', '5f8e2a1c3b4d4e6f9a7b1c2d3e4f5a6b', cfdiFixture('cfdi40-income')),
    'a uuid with a letter past f' => str_replace('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6g', cfdiFixture('cfdi40-income')),
    'an issuer rfc that is not one' => str_replace('Rfc="aaa010101aaa"', 'Rfc="AAA010101AAA; DROP"', cfdiFixture('cfdi40-income')),
    'an issuer rfc too short' => str_replace('Rfc="aaa010101aaa"', 'Rfc="AA010101AAA"', cfdiFixture('cfdi40-income')),
    'a receiver rfc that is not one' => str_replace('Rfc=" XAXX010101000 "', 'Rfc="'.str_repeat('X', 5000).'"', cfdiFixture('cfdi40-income')),
    'a receiver rfc with letters for its date' => str_replace('Rfc=" XAXX010101000 "', 'Rfc="XAXXAB0101000"', cfdiFixture('cfdi40-income')),
    'a receiver rfc with arabic-indic digits for its date' => str_replace('Rfc=" XAXX010101000 "', 'Rfc="XAXX٠١٠١٠١000"', cfdiFixture('cfdi40-income')),
    'two stamps' => str_replace('</cfdi:Complemento>', '<tfd:TimbreFiscalDigital Version="1.1" UUID="0A1B2C3D-4E5F-4A6B-8C7D-9E0F1A2B3C4D"/></cfdi:Complemento>', cfdiFixture('cfdi40-income')),
    'a date that is not one' => str_replace('Fecha="2026-11-20T21:45:10"', 'Fecha="2026-13-40T21:45:10"', cfdiFixture('cfdi40-income')),
]);

it('reads broken XML without a PHP warning', function (): void {
    set_error_handler(fn (int $level, string $message): never => throw new ErrorException($message, 0, $level));

    try {
        expect(cfdiRefusal('<a><b></a>'))->toBe('not_cfdi');
    } finally {
        restore_error_handler();
    }
    expect(libxml_get_errors())->toBe([]);
});

it('says each refusal in words the person can act on', function (): void {
    $message = function (string $xml): string {
        try {
            CfdiReader::read($xml);
        } catch (UnreadableCfdi $refused) {
            return $refused->getMessage();
        }

        return 'read';
    };

    expect($message('esto no es una factura'))->toBe('El archivo no es un CFDI válido.')
        ->and($message(cfdiFixture('cfdi40-doctype')))->toBe('El archivo no es un CFDI válido.')
        ->and($message(cfdiFixture('cfdi40-egreso')))->toBe('La factura debe ser de ingreso.')
        ->and($message(cfdiFixture('cfdi40-unstamped')))->toBe('La factura no está timbrada.')
        ->and($message(str_replace('Moneda="MXN"', 'Moneda="USD"', cfdiFixture('cfdi40-income'))))->toBe('La factura debe estar en pesos (MXN).')
        ->and($message(str_repeat(' ', 1024 * 1024 + 1)))->toBe('El archivo pasa de 1 MB.');
});

it('reads the amount of each concept with its key, in millionths of a peso, up to the six decimals of a CFDI', function (): void {
    $xml = str_replace('Importe="1000.00" ObjetoImp', 'Importe="1000.123456" ObjetoImp', cfdiFixture('cfdi40-income'));

    expect(CfdiReader::read($xml)->concepts)->toBe([
        ['key' => '90111800', 'amount' => 7_968_280_000],
        ['key' => '90101501', 'amount' => 1_000_123_456],
    ]);
});

it('reads as zero the amount of a concept that is not a number', function (string $amount): void {
    $xml = str_replace('Importe="1000.00" ObjetoImp', "Importe=\"{$amount}\" ObjetoImp", cfdiFixture('cfdi40-income'));

    expect(CfdiReader::read($xml)->concepts[1])->toBe(['key' => '90101501', 'amount' => 0]);
})->with(['empty' => [''], 'words' => ['mil'], 'seven decimals' => ['1.1234567'], 'negative' => ['-5']]);

it('reads the name of the issuer, trimmed, and none when the invoice does not say it', function (): void {
    expect(CfdiReader::read(cfdiFixture('cfdi40-income'))->issuerName)->toBe('HOTEL DE PRUEBA')
        ->and(CfdiReader::read(str_replace('Nombre="GASOLINERA DE PRUEBA"', 'Nombre="  GASOLINERA DE PRUEBA "', cfdiFixture('cfdi33-income')))->issuerName)->toBe('GASOLINERA DE PRUEBA')
        ->and(CfdiReader::read(str_replace(' Nombre="HOTEL DE PRUEBA"', '', cfdiFixture('cfdi40-income')))->issuerName)->toBeNull()
        ->and(CfdiReader::read(str_replace('Nombre="HOTEL DE PRUEBA"', 'Nombre="  "', cfdiFixture('cfdi40-income')))->issuerName)->toBeNull();
});
