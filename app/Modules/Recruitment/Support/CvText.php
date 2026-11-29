<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Smalot\PdfParser\Parser;
use Throwable;
use ZipArchive;

/**
 * The text of a candidate's CV, a PDF or a Word document, or null when there is none to read: a scan without a text
 * layer, a locked or broken file, or fewer than 200 letters and digits. It never throws: a CV it cannot read is a CV
 * without text, not an error.
 */
final class CvText
{
    private const int MINIMUM_CHARACTERS = 200; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** The largest `word/document.xml` it opens, so a small .docx cannot unpack into gigabytes. */
    private const int MAXIMUM_DOCUMENT_BYTES = 5 * 1024 * 1024; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,MultiplicationToDivision

    public function extract(string $bytes, string $mime): ?string
    {
        $text = match ($mime) {
            'application/pdf' => $this->pdf($bytes),
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => $this->docx($bytes),
            default => null,
        };

        if ($text === null) {
            return null;
        }

        $text = trim($text);

        return preg_match_all('/[\p{L}\p{N}]/u', $text) >= self::MINIMUM_CHARACTERS ? $text : null;
    }

    private function pdf(string $bytes): ?string
    {
        try {
            return (new Parser)->parseContent($bytes)->getText();
        } catch (Throwable) {
            return null;
        }
    }

    private function docx(string $bytes): ?string
    {
        // A temporary file the system removes when it is closed: ZipArchive only opens paths.
        $file = tmpfile();
        $xml = $file === false ? null : $this->documentXmlOf($file, $bytes);

        if ($xml === null) {
            return null;
        }

        // Paragraphs, line and page breaks and tabs become whitespace, so a surname never sticks to the next word.
        $xml = preg_replace(['/<\/w:p>/', '/<w:(?:br|cr)\b[^>]*\/>/', '/<w:tab\b[^>]*\/>/'], ["\n", "\n", "\t"], $xml);

        return $xml === null ? null : html_entity_decode(strip_tags($xml), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param  resource  $file */
    private function documentXmlOf($file, string $bytes): ?string
    {
        try {
            fwrite($file, $bytes);
            $path = stream_get_meta_data($file)['uri'] ?? null;

            return $path === null ? null : $this->documentXml($path);
        } finally {
            fclose($file);
        }
    }

    private function documentXml(string $path): ?string
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            return null;
        }

        try {
            $entry = $zip->statName('word/document.xml');

            if ($entry === false || $entry['size'] > self::MAXIMUM_DOCUMENT_BYTES) {
                return null;
            }

            // The size in the header can lie: read one byte past the limit and refuse if it is there.
            $xml = $zip->getFromName('word/document.xml', self::MAXIMUM_DOCUMENT_BYTES + 1);

            return $xml === false || strlen($xml) > self::MAXIMUM_DOCUMENT_BYTES ? null : $xml;
        } finally {
            $zip->close();
        }
    }
}
