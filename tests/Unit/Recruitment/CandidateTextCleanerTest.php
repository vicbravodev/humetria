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
