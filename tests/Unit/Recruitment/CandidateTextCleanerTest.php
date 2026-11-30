<?php

declare(strict_types=1);

use App\Modules\Assistant\Contracts\AiAccess;
use App\Modules\Assistant\Support\PersonalDataRedactor;
use App\Modules\Recruitment\Support\CandidateTextCleaner;

mutates(CandidateTextCleaner::class);

/** The cleaner with the real redaction of Humi behind the contract, so the masks it promises are the ones it applies. */
function cleaner(): CandidateTextCleaner
{
    return new CandidateTextCleaner(new class implements AiAccess
    {
        public function enabled(): bool
        {
            return true;
        }

        public function available(): bool
        {
            return true;
        }

        public function redact(string $text): string
        {
            return (new PersonalDataRedactor)->redact($text);
        }

        public function record(string $agent, int $inputTokens, int $outputTokens, int $latencyMs): void {}
    });
}

test('removes the known name in every variant', function () {
    $text = "José Pérez\nJOSE PEREZ, analista.\nReferencias: jose perez y la Sra. Pérez de la Torre.\nPe\u{301}rez firmó.";

    expect(cleaner()->clean($text, 'José Pérez'))
        ->toBe("[nombre]\n[nombre], analista.\nReferencias: [nombre] y la Sra. [nombre] de la Torre.\n[nombre] firmó.");
});

test('a name typed with decomposed accents is found too', function () {
    expect(cleaner()->clean('José Pérez, analista.', "Jose\u{301} Pe\u{301}rez"))->toBe('[nombre], analista.');
});

test('name parts shorter than three letters stay, and a part inside another word stays', function () {
    expect(cleaner()->clean('Ana de la Peña trabajó en Ananás y Penalty.', 'Ana de la Peña'))
        ->toBe('[nombre] trabajó en Ananás y Penalty.')
        ->and(cleaner()->clean('Trabajé con Ana y la PENA del área.', 'Ana de la Peña'))
        ->toBe('Trabajé con [nombre] y la [nombre] del área.');
});

test('removes birth dates and ages but keeps employment years', function () {
    $text = "Nací el 3 de mayo de 1990, el 03/05/1990, el 3-5-90 o el 1990-05-03.\n35 años. Edad: 35. EDAD 35 años.\nAnalista, 2018 – 2022, desde mayo de 2018; 10 años de experiencia.";

    expect(cleaner()->clean($text, 'José Pérez'))
        ->toBe("Nací el [fecha], el [fecha], el [fecha] o el [fecha].\n[edad]. [edad]. [edad].\nAnalista, 2018 – 2022, desde mayo de 2018; 10 años de experiencia.");
});

test('removes the personal-attribute lines', function () {
    $text = "Perfil\nEstado civil: casada\n  • Sexo: femenino\nNACIONALIDAD mexicana\n- Religión: católica\nReligion: ninguna\nFecha de nacimiento: 3 de mayo de 1990\nIdiomas: inglés";

    expect(cleaner()->clean($text, 'José Pérez'))
        ->toBe("Perfil\n[dato personal]\n[dato personal]\n[dato personal]\n[dato personal]\n[dato personal]\n[dato personal]\nIdiomas: inglés");
});

test('the cleaned text has no email, phone, CURP or RFC', function () {
    $text = 'Correo jose.perez@example.com, tel. 55 1234 5678 o +52 81 1234 5678, CURP PEGJ900503HDFRMS09, RFC PEGJ900503AB1.';

    expect(cleaner()->clean($text, 'José Pérez'))
        ->toBe('Correo [correo], tel. [teléfono] o [teléfono], CURP [CURP], RFC [RFC].');
});

test('a text with a broken byte is still cleaned, never passed through', function () {
    expect(cleaner()->clean("José Pérez \xC3 analista", 'José Pérez'))->toBe('[nombre] ? analista');
});

test('removes personal attributes in the middle of a line, up to the next separator', function () {
    $text = "Nombre: Ana Ruiz\tEstado civil: casada\tSexo: F\nPuesto: analista | Nacionalidad: mexicana | Inglés\nCiudad: León; Religión: católica";

    expect(cleaner()->clean($text, 'Ana Ruiz'))
        ->toBe("Nombre: [nombre]\t[dato personal]\t[dato personal]\nPuesto: analista |[dato personal]| Inglés\nCiudad: León;[dato personal]");
});

test('removes every header of the birth with its value', function () {
    $text = "Fecha de nac.: 1990\nAño de nacimiento: 1990\nAno de nacimiento: 1990\nNacimiento: 1990\nLugar de nacimiento: Puebla\nLugar y fecha de nacimiento: Puebla, Pue., 3 de mayo de 1990\nPuesto: analista";

    expect(cleaner()->clean($text, 'José Pérez'))
        ->toBe(str_repeat("[dato personal]\n", 6).'Puesto: analista');
});

test('removes dates in every common spelling', function (string $date) {
    expect(cleaner()->clean("Nací el {$date} en León.", 'José Pérez'))->toBe('Nací el [fecha] en León.');
})->with([
    '1990/05/03', '1990.05.03', '3 de Mayo, 1990', 'Mayo 3, 1990', 'mayo 3 1990', '03 may 1990', '03-may-1990',
    '3 sept. 1990', '1º de mayo de 1990', '1o. de mayo de 1990', '1° de mayo del 1990', "3 de\nmayo de 1990",
]);

test('an abbreviated month does not take part of a word', function () {
    expect(cleaner()->clean('Ascendí 3 mayores 2019 y 2 marcas 2020.', 'José Pérez'))->toBe('Ascendí 3 mayores 2019 y 2 marcas 2020.');
});

test('removes an age written without the tilde', function () {
    expect(cleaner()->clean('Tengo 35 anos. Edad: 35 anos. 10 anos de experiencia.', 'José Pérez'))
        ->toBe('Tengo [edad]. [edad]. 10 anos de experiencia.');
});

test('removes links and handles whole, so a name inside them does not leak', function () {
    $text = 'Perfil linkedin.com/in/joseperez, github.com/jperez y https://www.joseperez.mx/cv o www.jose-perez.net; joseperez@x y @jperez';

    expect(cleaner()->clean($text, 'José Pérez'))
        ->toBe('Perfil [enlace], [enlace] y [enlace] o [enlace]; [enlace] y [enlace]');
});

test('removes any domain or page that can carry the name', function () {
    expect(cleaner()->clean('Sitio joseperez.dev, about.me/joseperez y jose-perez.me', 'José Pérez'))
        ->toBe('Sitio [enlace], [enlace] y [enlace]');
});

test('abbreviations and technologies with a dot are not links', function () {
    $text = 'Grupo Industrial S.A. de C.V., Lic. en Admón. por la U.N.A.M., p.ej. ASP.NET, Node.js y Vue.js; a.io';

    expect(cleaner()->clean($text, 'José Pérez'))->toBe($text);
});

test('two or more spaces separate columns for the personal attributes', function () {
    expect(cleaner()->clean('Nombre: José Pérez  Estado civil: casado   Puesto: analista', 'José Pérez'))
        ->toBe('Nombre: [nombre]  [dato personal]   Puesto: analista');
});

test('a long line or a long run of dotted words is still cleaned, not emptied', function () {
    $dotted = str_repeat('aa.', 50_000);
    $long = str_repeat('palabra ', 20_000);

    expect(cleaner()->clean("{$dotted} José", 'José Pérez'))->toBe("{$dotted} [nombre]")
        ->and(cleaner()->clean("Sexo: {$long}\nJosé", 'José Pérez'))->toBe("[dato personal]\n[nombre]")
        ->and(cleaner()->clean('3 mayo'.str_repeat(' ', 200_000).'José', 'José Pérez'))->toBe('3 mayo'.str_repeat(' ', 200_000).'[nombre]');
});

test('a value aligned with spaces or a tab after its label goes with it', function (string $line, string $cleaned) {
    expect(cleaner()->clean($line, 'José Pérez'))->toBe($cleaned);
})->with([
    ['Estado civil:   casado', '[dato personal]'],
    ['Estado civil  Casado', '[dato personal]'],
    ["Sexo:\tMasculino", '[dato personal]'],
    ['Nacionalidad:  Mexicana  Religión:  Católica', '[dato personal]  [dato personal]'],
]);

test('a link with a path goes whole whatever its first label and case', function () {
    expect(cleaner()->clean('Sígueme en x.com/joseperez, t.me/joseperez y X.COM/JosePerez.', 'José Pérez'))
        ->toBe('Sígueme en [enlace], [enlace] y [enlace]');
});

test('a name without letters hides no word of the text', function () {
    expect(cleaner()->clean('Analista de calidad, 2 años.', '-- 123 --'))->toBe('Analista de calidad, [edad].');
});

test('gives back nothing, never the text as it came, when the pattern engine gives up on it', function () {
    $limit = ini_get('pcre.backtrack_limit');
    ini_set('pcre.backtrack_limit', '1');

    try {
        $cleaned = cleaner()->clean('José Pérez, soltero, nacido el 4 de mayo de 1990.', 'José Pérez');
    } finally {
        ini_set('pcre.backtrack_limit', (string) $limit);
    }

    expect($cleaned)->toBe('');
});
