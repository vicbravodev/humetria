<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use Illuminate\Support\Str;

/**
 * The employees CSV: its columns, its template, and reading a file as a person's spreadsheet saves it (Excel's
 * byte order mark, Windows encoding, commas or semicolons, CRLF).
 */
final class EmployeeCsv
{
    public const int MAX_ROWS = 2000;

    /**
     * The template's columns: every one the import reads. Only nombre, genero, centro_de_trabajo, area and puesto must be
     * in a file; without a pay scale column (categoria and nivel, fecha_de_ingreso, grupo, estado) or jefe, what a person
     * already has is left as it is, and without grupo they stay out of Compensation's cost. Without curp, or with its
     * cell empty, the CURP on file is left as it is.
     */
    public const array COLUMNS = ['nombre', 'correo', 'celular', 'genero', 'centro_de_trabajo', 'area', 'puesto', 'numero_de_empleado', 'categoria', 'nivel', 'fecha_de_ingreso', 'grupo', 'estado', 'jefe', 'curp'];

    /** A union's template: the company ID leads, and it is the only column a file must have. */
    public const array UNION_COLUMNS = ['numero_de_empleado', 'nombre', 'categoria', 'nivel', 'fecha_de_ingreso', 'grupo', 'estado', 'area', 'puesto'];

    private const array REQUIRED = ['nombre', 'genero', 'centro_de_trabajo', 'area', 'puesto'];

    public static function template(string $workCenter): string
    {
        // Four examples that import as they come and show every way to fill it: each gender, both date formats, the
        // state by name and by code, both groups, a manager who is another row, and a row with only what is required.
        $rows = [
            ['Laura Ruiz', 'laura@empresa.mx', '55 8765 4321', 'Mujer', $workCenter, 'Producción', 'Supervisora', 'A-000', 'Supervisión', 'B', '2022-01-10', 'Confianza', 'Querétaro', '', 'HEGG560427MVZRRL04'],
            ['Ana López', 'ana@empresa.mx', '55 1234 5678', 'Mujer', $workCenter, 'Producción', 'Operadora', 'A-001', 'Operativo', 'A', '2024-03-15', 'Sindicalizado', 'Querétaro', 'A-000', ''],
            ['Carlos Méndez', 'carlos@empresa.mx', '55 2345 6789', 'Hombre', $workCenter, 'Almacén', 'Montacarguista', 'A-002', 'Operativo', 'B', '15/08/2023', 'Sindicalizado', 'QUE', 'A-000', ''],
            ['Sam Torres', '', '55 3456 7890', 'Otro', $workCenter, 'Calidad', 'Inspector', 'A-003', '', '', '', '', '', '', ''],
        ];

        return "\u{FEFF}".implode(',', self::COLUMNS)."\n".implode('', array_map(fn (array $row): string => self::line($row)."\n", $rows));
    }

    public static function unionTemplate(): string
    {
        $example = ['A-001', 'Ana López', 'Operador', 'A', '2024-03-15', 'Sindicalizado', 'Querétaro', 'Producción', 'Operadora'];

        return "\u{FEFF}".implode(',', self::UNION_COLUMNS)."\n".self::line($example)."\n";
    }

    /**
     * The file's rows, each keyed by column, without the empty ones; or what keeps the whole file from being read.
     * A union's file needs only the company ID column.
     *
     * @return array{error: string|null, rows: list<array<string, string>>}
     */
    public static function read(string $content, bool $union = false): array
    {
        $text = self::utf8($content);
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $header = array_shift($lines) ?? '';
        $delimiter = substr_count($header, ';') > substr_count($header, ',') ? ';' : ',';
        $columns = array_map(fn (?string $name): string => Str::of((string) $name)->ascii()->lower()->trim()->replaceMatches('/\s+/', '_')->toString(), str_getcsv($header, $delimiter, '"', ''));

        foreach ($union ? ['numero_de_empleado'] : self::REQUIRED as $required) {
            if (! in_array($required, $columns, true)) {
                return ['error' => "Falta la columna «{$required}». Usa la plantilla.", 'rows' => []];
            }
        }

        $rows = [];

        foreach ($lines as $line) {
            $cells = array_map(fn (?string $cell): string => trim((string) $cell), str_getcsv($line, $delimiter, '"', ''));

            if (implode('', $cells) !== '') {
                $rows[] = array_combine($columns, array_pad(array_slice($cells, 0, count($columns)), count($columns), ''));
            }
        }

        return match (true) {
            $rows === [] => ['error' => 'El archivo no tiene empleados.', 'rows' => []],
            count($rows) > self::MAX_ROWS => ['error' => 'El archivo tiene más de 2,000 empleados. Divídelo en varios.', 'rows' => []],
            default => ['error' => null, 'rows' => $rows],
        };
    }

    /**
     * A date as a spreadsheet writes it, AAAA-MM-DD or DD/MM/AAAA, as AAAA-MM-DD; null when it is neither or does not exist.
     */
    public static function date(string $text): ?string
    {
        if (preg_match('#\A(\d{4})-(\d{2})-(\d{2})\z#', $text, $iso) === 1) {
            [, $year, $month, $day] = $iso;
        } elseif (preg_match('#\A(\d{1,2})/(\d{1,2})/(\d{4})\z#', $text, $mexican) === 1) {
            [, $day, $month, $year] = $mexican;
        } else {
            return null;
        }

        return checkdate((int) $month, (int) $day, (int) $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }

    /** Text as UTF-8 without a byte order mark: a file that is not valid UTF-8 is read as Windows-1252, as Excel saves it. */
    private static function utf8(string $content): string
    {
        $text = str_starts_with($content, "\u{FEFF}") ? substr($content, 3) : $content;

        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    /**
     * @param  list<string>  $cells
     */
    private static function line(array $cells): string
    {
        return implode(',', array_map(fn (string $cell): string => str_contains($cell, ',') ? '"'.str_replace('"', '""', $cell).'"' : $cell, $cells));
    }
}
