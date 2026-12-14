<?php

declare(strict_types=1);

use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

mutates(SignupLink::class, SignupRequest::class);

/**
 * The database guards the signup links and the requests they collect on its own, whatever path writes them.
 */
function rawSignupLink(array $overrides = []): array
{
    $workCenter = WorkCenter::factory()->create();

    return [
        ...SignupLink::factory()->raw(['tenant_id' => $workCenter->tenant_id, 'work_center_id' => $workCenter->id]),
        'id' => Str::uuid()->toString(),
        'token_hash' => hash('sha256', Str::random(32)),
        'token_encrypted' => 'x',
        ...$overrides,
    ];
}

function rawSignupRequest(array $overrides = []): array
{
    $link = SignupLink::factory()->create();

    return [
        ...SignupRequest::factory()->raw(['tenant_id' => $link->tenant_id, 'signup_link_id' => $link->id, 'work_center_id' => $link->work_center_id]),
        'id' => Str::uuid()->toString(),
        ...$overrides,
    ];
}

it('stores ids as random UUID v4', function (): void {
    expect(Str::isUuid(SignupLink::factory()->create()->id, 4))->toBeTrue()
        ->and(Str::isUuid(SignupRequest::factory()->create()->id, 4))->toBeTrue();
});

it('keeps the token only as its hash and encrypted, and the keyword encrypted', function (): void {
    $link = SignupLink::factory()->withToken('Abcdefghijklmnopqrstuvwxyz012345')->create(['keyword' => 'LOBO']);
    $row = DB::table('signup_links')->where('id', $link->id)->sole();

    expect($row->token_hash)->toBe(hash('sha256', 'Abcdefghijklmnopqrstuvwxyz012345'))
        ->and($row->token_encrypted)->not->toContain('Abcdefghijklmnopqrstuvwxyz012345')
        ->and($row->keyword)->not->toContain('LOBO')
        ->and($link->fresh()?->token())->toBe('Abcdefghijklmnopqrstuvwxyz012345')
        ->and($link->fresh()?->keyword)->toBe('LOBO');
});

it('casts the statuses and dates of a link and a request', function (): void {
    $link = SignupLink::factory()->create()->fresh();
    $request = SignupRequest::factory()->create()->fresh();

    expect($link?->status)->toBe(SignupLinkStatus::Open)
        ->and($link?->expires_at)->toBeInstanceOf(Carbon\CarbonImmutable::class)
        ->and($request?->status)->toBe(SignupRequestStatus::Pending)
        ->and($request?->gender)->toBe(App\Modules\Organization\Enums\Gender::Female)
        ->and($request?->duplicate_match)->toBeNull();
});

it('allows one live link per work center, and any number of closed ones', function (): void {
    $link = SignupLink::factory()->create();
    SignupLink::factory()->closed()->create(['tenant_id' => $link->tenant_id, 'work_center_id' => $link->work_center_id]);

    DB::table('signup_links')->insert(rawSignupLink(['tenant_id' => $link->tenant_id, 'work_center_id' => $link->work_center_id]));
})->throws(QueryException::class, 'signup_links_one_live_per_center');

it('rejects a work center or an area of another company', function (string $column): void {
    $row = rawSignupLink();
    $foreign = $column === 'work_center_id' ? WorkCenter::factory()->create()->id : Area::factory()->create()->id;

    DB::table('signup_links')->insert([...$row, $column => $foreign]);
})->throws(QueryException::class, 'foreign key')->with(['work_center_id', 'area_id']);

it('closes a link only with the moment it closed', function (array $overrides): void {
    DB::table('signup_links')->insert(rawSignupLink($overrides));
})->throws(QueryException::class, 'signup_links_closed_at')->with([
    'closed without a moment' => [['status' => 'closed', 'closed_at' => null]],
    'open with a moment' => [['status' => 'open', 'closed_at' => now()]],
]);

it('knows only its statuses', function (): void {
    DB::table('signup_links')->insert(rawSignupLink(['status' => 'archived']));
})->throws(QueryException::class, 'signup_links_status_known');

it('rejects a request of a link or a work center of another company', function (string $column): void {
    $row = rawSignupRequest();
    $foreign = $column === 'signup_link_id' ? SignupLink::factory()->create()->id : WorkCenter::factory()->create()->id;

    DB::table('signup_requests')->insert([...$row, $column => $foreign]);
})->throws(QueryException::class, 'foreign key')->with(['signup_link_id', 'work_center_id']);

it('rejects an employee of another company on a request', function (string $column): void {
    DB::table('signup_requests')->insert(rawSignupRequest([$column => Employee::factory()->create()->id]));
})->throws(QueryException::class, 'foreign key')->with(['employee_id', 'matched_employee_id']);

it('requires an email or a mobile', function (): void {
    DB::table('signup_requests')->insert(rawSignupRequest(['email' => null, 'mobile' => null]));
})->throws(QueryException::class, 'signup_requests_contact');

it('keeps the email lowercase, the mobile in E.164 and a name that is not blank', function (array $overrides, string $constraint): void {
    DB::table('signup_requests')->insert(rawSignupRequest($overrides));
})->throws(QueryException::class)->with([
    'uppercase email' => [['email' => 'Ana@Example.com'], 'signup_requests_email_lower'],
    'mobile without its country' => [['mobile' => '5512345678'], 'signup_requests_mobile_e164'],
    'blank name' => [['name' => '   '], 'signup_requests_name_present'],
]);

it('knows only its statuses, genders and matches', function (array $overrides): void {
    DB::table('signup_requests')->insert(rawSignupRequest($overrides));
})->throws(QueryException::class, '_known')->with([
    [['status' => 'discarded', 'decided_at' => now()]],
    [['gender' => 'x']],
    [['duplicate_match' => 'maybe']],
]);

it('decides a request only with the moment it was decided', function (array $overrides): void {
    DB::table('signup_requests')->insert(rawSignupRequest($overrides));
})->throws(QueryException::class, 'signup_requests_decided_at')->with([
    'approved without a moment' => [['status' => 'approved', 'decided_at' => null]],
    'pending with a moment' => [['status' => 'pending', 'decided_at' => now()]],
]);

it('accepts a privacy notice version from 1', function (): void {
    DB::table('signup_requests')->insert(rawSignupRequest(['notice_version' => 0]));
})->throws(QueryException::class, 'signup_requests_notice_version');

it('removes the requests of a link with it', function (): void {
    $request = SignupRequest::factory()->create();

    DB::table('signup_links')->where('id', $request->signup_link_id)->delete();

    expect(DB::table('signup_requests')->where('id', $request->id)->exists())->toBeFalse();
});

it('lets the factories build each status', function (): void {
    expect(SignupLink::factory()->paused()->create()->status)->toBe(SignupLinkStatus::Paused)
        ->and(SignupLink::factory()->closed()->create()->closed_at)->not->toBeNull()
        ->and(SignupLink::factory()->expired()->create()->expires_at->isPast())->toBeTrue()
        ->and(SignupRequest::factory()->approved()->create()->status)->toBe(SignupRequestStatus::Approved)
        ->and(SignupRequest::factory()->rejected()->create()->decided_at)->not->toBeNull()
        ->and(SignupRequest::factory()->matching(SignupMatch::Possible)->create()->duplicate_match)->toBe(SignupMatch::Possible);
});
