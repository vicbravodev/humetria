<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Demos\Contracts\DemoLeads;
use App\Modules\Demos\Enums\DemoStatus;
use App\Modules\Demos\Models\DemoRequest;
use App\Modules\Demos\Support\DemoLeadRegistry;

mutates(DemoLeadRegistry::class);

it('reads the phone, the owner and the status of a demo request, for a conversation to start from it', function (): void {
    $owner = User::factory()->create();
    $request = DemoRequest::factory()->create(['whatsapp' => '+14155550123', 'company' => 'Acme', 'tenant_id' => null]);
    $request->forceFill(['owner_user_id' => $owner->id, 'status' => DemoStatus::Contacted])->save();
    $unowned = DemoRequest::factory()->create();

    $lead = app(DemoLeads::class)->find($request->id);

    expect($lead?->whatsapp)->toBe('+14155550123')
        ->and($lead?->ownerUserId)->toBe($owner->id)
        ->and($lead?->statusLabel)->toBe('Contactada')
        ->and(app(DemoLeads::class)->find($unowned->id)?->ownerUserId)->toBeNull();
});
