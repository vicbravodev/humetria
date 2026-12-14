<?php

declare(strict_types=1);

use App\Modules\Expenses\Support\ReceiptLock;

mutates(ReceiptLock::class);

// The keys of the receipts an action locks (plan «Por enviar», §4): one per receipt of the company, always in the same order,
// so two actions that lock the same receipts never wait on each other in a circle.

it('keys a receipt by its company, the UUID of an invoice whatever its case', function (): void {
    expect(ReceiptLock::keysInOrder('tenant-a', ['5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B']))->toBe(['tenant-a:5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b'])
        ->and(ReceiptLock::keysInOrder('tenant-b', ['5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b']))->toBe(['tenant-b:5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b']);
});

it('orders the keys and takes each once, whatever the order they came in', function (): void {
    expect(ReceiptLock::keysInOrder('t', ['c', 'A', 'b', 'a']))->toBe(['t:a', 't:b', 't:c'])
        ->and(ReceiptLock::keysInOrder('t', ['b', 'a']))->toBe(ReceiptLock::keysInOrder('t', ['a', 'b']));
});

it('leaves out what has no receipt', function (): void {
    expect(ReceiptLock::keysInOrder('t', [null, 'a', null]))->toBe(['t:a'])
        ->and(ReceiptLock::keysInOrder('t', [null]))->toBe([])
        ->and(ReceiptLock::keysInOrder('t', []))->toBe([]);
});
