<?php

declare(strict_types=1);

use App\Modules\Recruitment\Support\CvText;

mutates(CvText::class);

const PDF_MIME = 'application/pdf';
const DOCX_MIME = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

function cvTextFixture(string $name): string
{
    return (string) file_get_contents(__DIR__."/../../Fixtures/recruitment/{$name}");
}

/** A .docx whose body is the given paragraphs, built on disk and read back as bytes. */
function docxWith(string $documentXml): string
{
    $path = tempnam(sys_get_temp_dir(), 'docx');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString('word/document.xml', $documentXml);
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

function paragraphs(string ...$texts): string
{
    $body = implode('', array_map(fn (string $text): string => "<w:p><w:r><w:t>{$text}</w:t></w:r></w:p>", $texts));

    return '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="x"><w:body>'.$body.'</w:body></w:document>';
}

test('extracts text from the PDF and the DOCX fixtures', function () {
    $pdf = (new CvText)->extract(cvTextFixture('cv.pdf'), PDF_MIME);
    $docx = (new CvText)->extract(cvTextFixture('cv.docx'), DOCX_MIME);

    expect($pdf)->toContain('José Pérez Gómez')
        ->toContain('Universidad Autónoma de Querétaro')
        ->and($docx)->toContain('José Pérez Gómez')
        ->toContain('Contadora Integral & Asociados')
        ->and(explode("\n", (string) $docx))->toContain('Analista de nómina');
});

test('scanned, locked and broken PDFs return null without throwing', function (string $fixture) {
    expect((new CvText)->extract(cvTextFixture($fixture), PDF_MIME))->toBeNull();
})->with(['scanned.pdf', 'locked.pdf', 'broken.pdf']);

test('a text with fewer than 200 letters and digits is not readable', function () {
    $words = str_repeat('a', 100).' '.str_repeat('1', 99);

    expect((new CvText)->extract(docxWith(paragraphs($words, ' ', '—')), DOCX_MIME))->toBeNull()
        ->and((new CvText)->extract(docxWith(paragraphs($words.'1')), DOCX_MIME))->toBe($words.'1');
});

test('a DOCX that is not a zip, has no body or has a huge body returns null', function (string $bytes) {
    expect((new CvText)->extract($bytes, DOCX_MIME))->toBeNull();
})->with([
    'not a zip' => fn () => cvTextFixture('cv.pdf'),
    'no body' => fn () => (function (): string {
        $path = tempnam(sys_get_temp_dir(), 'docx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('word/other.xml', paragraphs(str_repeat('a', 300)));
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    })(),
    'over 5 MB' => fn () => docxWith(paragraphs(str_repeat('a', 5 * 1024 * 1024))),
]);

test('any other type of file returns null', function () {
    expect((new CvText)->extract(cvTextFixture('cv.pdf'), 'text/plain'))->toBeNull();
});

test('line breaks, page breaks and tabs of a DOCX keep the words apart', function () {
    $runs = 'José Pérez</w:t><w:br w:type="page"/><w:t>Gómez</w:t><w:cr/><w:t>Ruiz</w:t><w:br /><w:t>Díaz</w:t><w:tab w:val="1"/><w:t>'.str_repeat('a', 200);

    expect((new CvText)->extract(docxWith(paragraphs($runs)), DOCX_MIME))
        ->toBe("José Pérez\nGómez\nRuiz\nDíaz\t".str_repeat('a', 200));
});

test('opens a document body of exactly 5 MB, and not one byte more', function (int $bytes, bool $read) {
    $empty = paragraphs('');
    $xml = str_replace('<w:t></w:t>', '<w:t>'.str_repeat('a', $bytes - strlen($empty)).'</w:t>', $empty);

    expect(strlen($xml))->toBe($bytes)
        ->and((new CvText)->extract(docxWith($xml), DOCX_MIME) !== null)->toBe($read);
})->with(['5 MB' => [5 * 1024 * 1024, true], 'one byte more' => [5 * 1024 * 1024 + 1, false]]);
