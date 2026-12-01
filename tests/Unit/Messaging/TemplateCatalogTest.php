<?php

declare(strict_types=1);

use App\Modules\Messaging\Contracts\TemplateCatalog;
use App\Modules\Messaging\Support\TemplateRegistry;
use Tests\TestCase;

uses(TestCase::class);

mutates(TemplateRegistry::class);

/*
 * A template goes out by WhatsApp only when its name is in whatsapp.templates.enabled: the ones Meta approved ship in the list,
 * and WHATSAPP_TEMPLATES_ENABLED adds one Meta approves later without waiting for a deploy.
 */

it('enables an approved template by default, MARKETING ones included', function (string $key): void {
    expect(resolve(TemplateCatalog::class)->enabled($key))->toBeTrue();
})->with(['leave_decision_v1', 'trauma_invite_v1']);

it('enables nothing with an empty list', function (): void {
    config(['whatsapp.templates.enabled' => []]);

    expect(resolve(TemplateCatalog::class)->enabled('leave_decision_v1'))->toBeFalse();
});

it('enables a registered template only once its name is in the list', function (): void {
    config(['whatsapp.templates.enabled' => ['leave_decision_v1']]);
    expect(resolve(TemplateCatalog::class)->enabled('leave_to_decide_v1'))->toBeFalse();

    config(['whatsapp.templates.enabled' => ['leave_decision_v1', 'leave_to_decide_v1']]);
    expect(resolve(TemplateCatalog::class)->enabled('leave_to_decide_v1'))->toBeTrue();
});

it('says no to a template it does not know, without throwing, even when the list names it', function (): void {
    expect(resolve(TemplateCatalog::class)->enabled('nope_v1'))->toBeFalse();

    config(['whatsapp.templates.enabled' => ['nope_v1']]);
    expect(resolve(TemplateCatalog::class)->enabled('nope_v1'))->toBeFalse();
});
