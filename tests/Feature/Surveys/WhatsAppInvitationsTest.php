<?php

declare(strict_types=1);

use App\Modules\Messaging\Data\InvitationReference;
use Database\Factories\Messaging\DeliveryFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * An invitation of an application by roster goes by WhatsApp when the company puts WhatsApp first and the person has a phone:
 * a template by mode that never names the survey, the personal link in its button. Messaging follows it by its invitation type.
 */

it('lets messaging_deliveries follow the two survey invitation types of an application, and nothing made up', function (string $type): void {
    $delivery = DeliveryFactory::new()->create(['invitation_type' => $type, 'source_type' => InvitationReference::SURVEY_APPLICATION]);

    expect($delivery->invitation_type)->toBe($type)
        ->and(fn () => DB::transaction(fn () => DeliveryFactory::new()->create(['invitation_type' => 'survey_invitation_other', 'source_type' => InvitationReference::SURVEY_APPLICATION])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DeliveryFactory::new()->create(['invitation_type' => $type, 'source_type' => 'survey_other'])))->toThrow(QueryException::class);
})->with(['survey_invitation_anonymous', 'survey_invitation_identified']);

it('keeps the types of the other modules followed', function (): void {
    DeliveryFactory::new()->create(['invitation_type' => InvitationReference::WORKER_ACCESS_LINK, 'source_type' => InvitationReference::WORKER_ACCESS]);
    DeliveryFactory::new()->create(['invitation_type' => InvitationReference::ENGAGEMENT_INVITATION, 'source_type' => InvitationReference::ENGAGEMENT_SURVEY]);

    expect(App\Modules\Messaging\Models\Delivery::query()->count())->toBe(2);
});
