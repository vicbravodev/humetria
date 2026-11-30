<?php

declare(strict_types=1);

/*
 * What a worker, a candidate or a complainant reads is the company's system: no sentence of theirs names the platform. The seal
 * («hecho con humetría», an image) is the only mark of Humetría they see. Comments may name it.
 */
it('names no platform in the copy a worker or a complainant reads', function (string $path): void {
    $code = array_filter(
        explode("\n", (string) file_get_contents(dirname(__DIR__, 2).'/'.$path)),
        static fn (string $line): bool => ! preg_match('#^\s*(\*|/\*|//)#', $line),
    );

    expect(implode("\n", $code))->not->toMatch('/Humetr[ií]a/u');
})->with([
    'resources/js/lib/attendance/offline-text.ts',
    'resources/js/lib/attendance/offline-readiness.ts',
    'resources/js/lib/attendance/week-messages.ts',
    'resources/js/lib/attendance/punch-problem.ts',
    'resources/js/components/attendance/punch-plan-b.tsx',
    'resources/js/components/attendance/qr-denied.tsx',
    'resources/js/components/worker-access/device-key-card.tsx',
    'resources/js/components/worker-access/push-offer.tsx',
    'resources/js/lib/pwa/sw-rules.ts',
    'resources/js/components/complaints-public/story-category-field.tsx',
    'resources/js/offline.tsx',
    'app/Modules/Disclosure/Support/Writing/ComplaintTemplate.php',
]);
