<?php

declare(strict_types=1);

use App\Support\PrintedDocument;
use Carbon\CarbonImmutable;

mutates(PrintedDocument::class);

it('names a printed document by its module, the year and the end of its audit entry', function (): void {
    expect(PrintedDocument::folio('QUE', '0f1e2d3c-4b5a-4978-8a6b-1234abcd5678', CarbonImmutable::parse('2026-12-02')))->toBe('QUE-2026-ABCD5678');
});

it('keeps a text inside its CSS string and inside its style block', function (): void {
    expect(PrintedDocument::cssText("La \"Mejor\" \\ </style>\r\n SA"))->toBe('La ”Mejor”  ‹/style›   SA');
});
