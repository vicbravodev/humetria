<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Http\Controllers\CorrectionController;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Support\CorrectionDays;
use App\Modules\Attendance\Support\CorrectionPages;
use App\Modules\Attendance\Support\CorrectionPreview;
use App\Modules\Attendance\Support\TouchedWeeks;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia;

mutates(CorrectionController::class, CorrectionDays::class, CorrectionPages::class, CorrectionPreview::class, TouchedWeeks::class);

/** The queries of the queue, whatever its rows: the counts (two of them of the marks made without a connection), the page of days, their requests, people and marks, the zones of their centers, and the request in view with its day, weeks and schedule, and what backs it (its last 4 same weekdays in two, the deliveries not accepted that day and the requests before). */
const QUEUE_QUERIES = 33;

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->start = AttendanceMark::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start,
        'marked_at' => CarbonImmutable::parse('2026-11-10 09:20', 'America/Mexico_City')->utc(),
        'latitude' => '19.432712', 'longitude' => '-99.133298', 'accuracy_m' => 12.5, 'distance_m' => 11.25,
    ]);
});

/** A request of `$person` asked `$daysAgo` days ago for a local time. */
function queued(Employee $person, ?AttendanceMark $mark, MarkType $type, string $local, int $daysAgo = 0, string $reason = 'Llegué a las 9, el QR no cargaba.'): CorrectionRequest
{
    return CorrectionRequest::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'mark_id' => $mark?->id, 'type' => $type, 'reason' => $reason,
        'proposed_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'created_at' => now()->subDays($daysAgo),
    ]);
}

function queueUrl(array $query = []): string
{
    return route('tenant.attendance.corrections.index', ['acme', ...$query]);
}

describe('the queue', function (): void {
    it('shows RH one row for each person and day with something waiting, oldest first, with each mark asked and its reason', function (): void {
        $start = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00', 1);
        $end = queued($this->ana, null, MarkType::End, '2026-11-10 23:50', 0, 'Olvidé marcar mi salida.');
        $before = queued($this->ana, null, MarkType::Start, '2026-11-09 09:00', 3);
        $this->actingAs($this->hr);

        $response = $this->get(queueUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('attendance/corrections')
            ->where('status', 'pending')
            ->where('filters', ['q' => ''])
            ->where('counts', ['pending' => 2, 'approved' => 0, 'rejected' => 0, 'offline' => 0, 'not_accepted' => 0])
            ->where('canResolve', true)
            ->where('requests.total', 2)
            ->where('requests.per_page', 25)
            ->where('requests.data.0.id', $before->id)
            ->where('requests.data.1', [
                'id' => $start->id,
                'person' => ['name' => 'Ana López', 'jobTitle' => 'Operadora'],
                'day' => '2026-11-10',
                'askedAt' => '2026-11-10 12:00',
                'ageDays' => 1,
                'status' => 'pending',
                'items' => [
                    ['id' => $start->id, 'markId' => $this->start->id, 'type' => 'start', 'requestedAt' => '2026-11-10 09:00', 'previousAt' => '2026-11-10 09:20', 'status' => 'pending', 'reason' => 'Llegué a las 9, el QR no cargaba.', 'note' => null],
                    // 23:50 local is 05:50 of the next day in UTC: shown on its local day.
                    ['id' => $end->id, 'markId' => null, 'type' => 'end', 'requestedAt' => '2026-11-10 23:50', 'previousAt' => null, 'status' => 'pending', 'reason' => 'Olvidé marcar mi salida.', 'note' => null],
                ],
            ]));

        expect($response->getContent())->not->toContain('19.4327')->not->toContain('latitude')->not->toContain('accuracy')->not->toContain('distance')->not->toContain('credential_id');
    });

    it('lists the marks of a day in the order the record has them, also when a time asked does not fit', function (): void {
        $end = AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::End, 'marked_at' => CarbonImmutable::parse('2026-11-10 09:30', 'America/Mexico_City')->utc()]);
        // Asked 06:58 meaning 18:58: by the time asked it would read before the start.
        queued($this->ana, $end, MarkType::End, '2026-11-10 06:58');
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 08:56');
        $this->actingAs($this->hr);

        $this->get(queueUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.data.0.items.0.type', 'start')
            ->where('requests.data.0.items.1.type', 'end'));
    });

    it('keeps a day with something waiting among the pending, showing only what waits', function (): void {
        $start = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00', 1);
        $this->actingAs($this->hr)->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $start->id, 'approve' => true]]]);
        $end = queued($this->ana, null, MarkType::End, '2026-11-10 18:00');

        $this->get(queueUrl())->assertInertia(fn (AssertableInertia $page) => $page
            ->where('counts.pending', 1)->where('counts.approved', 0)
            ->where('requests.data.0.id', $end->id)->has('requests.data.0.items', 1));
        $this->get(queueUrl(['status' => 'approved']))->assertInertia(fn (AssertableInertia $page) => $page->where('requests.total', 0));
    });

    it('lists a resolved day with something approved among the approved, in part when something was rejected', function (): void {
        $start = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 07:00', 1);
        $end = queued($this->ana, null, MarkType::End, '2026-11-10 16:30', 1);
        $this->actingAs($this->hr)->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $start->id, 'approve' => false], ['id' => $end->id, 'approve' => true]], 'note' => 'Llegaste a las 9:20.']);

        $this->get(queueUrl(['status' => 'rejected']))->assertInertia(fn (AssertableInertia $page) => $page->where('requests.total', 0)->where('counts.rejected', 0)->where('counts.approved', 1));
        $this->get(queueUrl(['status' => 'approved']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.data.0.status', 'partial')
            ->where('requests.data.0.items.0.status', 'rejected')->where('requests.data.0.items.0.note', 'Llegaste a las 9:20.')
            ->where('requests.data.0.items.1.status', 'approved'));
        // Both resolved at once, so one notice went out.
        openRequest($end->id)->assertInertia(fn (AssertableInertia $page) => $page->where('detail.oneNotice', true));
    });

    it('says a day resolved at two moments sent more than one notice', function (): void {
        $start = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00', 1);
        $end = queued($this->ana, null, MarkType::End, '2026-11-10 18:00', 1);
        $this->actingAs($this->hr)->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $start->id, 'approve' => true]]]);
        $this->travel(5)->minutes();
        $this->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $end->id, 'approve' => true]]]);

        openRequest($end->id)->assertInertia(fn (AssertableInertia $page) => $page->where('detail.oneNotice', false)->where('detail.resolvedAt', '2026-11-11 12:05'));
    });

    it('forgets a rejected request once its mark was asked again and approved: the day reads approved', function (): void {
        $wrong = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 07:00', 1);
        $this->actingAs($this->hr)->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $wrong->id, 'approve' => false]], 'note' => 'Esa hora no es.']);
        $right = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $right->id, 'approve' => true]]]);

        $this->get(queueUrl(['status' => 'approved']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.data.0.status', 'approved')->has('requests.data.0.items', 1)->where('requests.data.0.items.0.id', $right->id));
    });

    it('shows the requests of a state, its RH note with them', function (): void {
        $approved = queued($this->ana, null, MarkType::Start, '2026-11-09 09:00');
        $approved->update(['status' => CorrectionStatus::Rejected, 'resolved_by' => $this->hr->id, 'resolved_at' => now(), 'note' => 'Llegaste a las 9:20.']);
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr);

        $this->get(queueUrl(['status' => 'rejected']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('status', 'rejected')
            ->where('counts', ['pending' => 1, 'approved' => 0, 'rejected' => 1, 'offline' => 0, 'not_accepted' => 0])
            ->where('requests.total', 1)
            ->where('requests.data.0.items.0.note', 'Llegaste a las 9:20.'));
        $this->get(queueUrl(['status' => 'everything']))->assertInertia(fn (AssertableInertia $page) => $page->where('status', 'pending')->where('requests.total', 1));
    });

    it('keeps the time the mark had before for an approved request, named as such, next to the time approved', function (): void {
        $request = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr)->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $request->id, 'approve' => true]]]);

        $this->get(queueUrl(['status' => 'approved']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.data.0.status', 'approved')
            ->where('requests.data.0.items.0.previousAt', '2026-11-10 09:20')
            ->where('requests.data.0.items.0.requestedAt', '2026-11-10 09:00')
            ->missing('requests.data.0.items.0.currentAt'));
    });

    it('pages the queue 25 days at a time', function (): void {
        foreach (range(1, 26) as $day) {
            queued($this->ana, null, MarkType::Start, sprintf('2026-10-%02d 09:00', $day), $day);
            queued($this->ana, null, MarkType::End, sprintf('2026-10-%02d 18:00', $day), $day);
        }
        $this->actingAs($this->hr);

        $this->get(queueUrl(['page' => 2]))->assertInertia(fn (AssertableInertia $page) => $page->where('requests.total', 26)->has('requests.data', 1)->where('requests.current_page', 2));
    });

    it('searches by the person\'s name, without case or accents', function (): void {
        $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Roberto Díaz']);
        queued($this->ana, null, MarkType::Start, '2026-11-10 09:00');
        queued($bob, null, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr);

        $this->get(queueUrl(['q' => 'LOPEZ']))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('filters', ['q' => 'LOPEZ'])
            ->where('requests.total', 1)
            ->where('requests.data.0.person.name', 'Ana López'));
    });

    it('reads the queue in a fixed number of queries, however many rows', function (): void {
        foreach (range(1, 5) as $day) {
            queued(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]), null, MarkType::Start, '2026-11-10 09:00', $day);
        }
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr);

        $this->expectsDatabaseQueryCount(QUEUE_QUERIES);
        $this->get(queueUrl())->assertOk();
    });

    it('lets a viewer read the queue, without resolving', function (): void {
        queued($this->ana, null, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->get(queueUrl())->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canResolve', false)->where('requests.total', 1));
    });

    it('hides from a viewer the reason a person wrote and the note of who resolved it: free text that may be medical', function (): void {
        $pending = queued($this->ana, null, MarkType::Start, '2026-11-10 09:00');
        $pending->update(['reason' => 'Fui a una cita con el cardiólogo']);
        $resolved = queued($this->ana, null, MarkType::End, '2026-11-09 18:00');
        $resolved->update(['status' => CorrectionStatus::Rejected, 'note' => 'Me avisó que estuvo en urgencias', 'resolved_at' => now(), 'resolved_by' => $this->hr->id]);

        $props = fn (string $status): array => $this->get(queueUrl(['status' => $status]))->assertOk()->inertiaProps();

        $this->actingAs($this->hr);
        expect($props('pending')['requests']['data'][0]['items'][0])->toMatchArray(['reason' => 'Fui a una cita con el cardiólogo'])
            ->and($props('rejected')['requests']['data'][0]['items'][0])->toMatchArray(['note' => 'Me avisó que estuvo en urgencias']);

        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));
        $pendingProps = $props('pending');
        $approvedProps = $props('rejected');

        expect($pendingProps['requests']['data'][0]['items'][0]['reason'])->toBeNull()
            ->and($pendingProps['detail']['items'][0]['reason'])->toBeNull()
            ->and($approvedProps['requests']['data'][0]['items'][0]['note'])->toBeNull()
            ->and($approvedProps['detail']['items'][0]['note'])->toBeNull()
            ->and(json_encode([$pendingProps, $approvedProps]))->not->toContain('cardiólogo')->not->toContain('urgencias');
    });

    it('never lists the requests of another company', function (): void {
        $globex = Tenant::factory()->create();
        CorrectionRequest::factory()->create(['tenant_id' => $globex->id]);
        workIn($this->tenant);
        $this->actingAs($this->hr);

        $this->get(queueUrl())->assertInertia(fn (AssertableInertia $page) => $page->where('requests.total', 0)->where('counts.pending', 0));
    });

    it('answers 404 to a union account', function (): void {
        $union = Tenant::factory()->union()->create();
        $this->actingAs(memberOf($union, TenantRole::Owner));

        $this->get(route('tenant.attendance.corrections.index', $union->slug))->assertNotFound();
    });
});

describe('the request in view', function (): void {
    /** The request open in the page: `detail` of `selectedId`. */
    function openRequest(?string $id = null): Illuminate\Testing\TestResponse
    {
        return test()->get(queueUrl($id === null ? [] : ['request' => $id]))->assertOk();
    }

    it('shows the time asked and the mark\'s in the same zone, the mark\'s, for a mark taken on a trip', function (): void {
        $tijuana = AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->start->work_center_id, 'type' => MarkType::End,
            'marked_at' => CarbonImmutable::parse('2026-11-10 18:00', 'America/Tijuana')->utc(), 'timezone' => 'America/Tijuana',
        ]);
        CorrectionRequest::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'mark_id' => $tijuana->id, 'type' => MarkType::End,
            'reason' => 'Salí a las 17:50 en Tijuana.', 'proposed_at' => CarbonImmutable::parse('2026-11-10 17:50', 'America/Tijuana')->utc(),
        ]);
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('requests.data.0.items.0.requestedAt', '2026-11-10 17:50')
            ->where('requests.data.0.items.0.previousAt', '2026-11-10 18:00')
            ->where('detail.items.0.requestedAt', '2026-11-10 17:50'));
    });

    it('opens the day that has waited longest, with its person, what they ask and why', function (): void {
        $first = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00', 2);
        queued($this->ana, null, MarkType::End, '2026-11-09 18:00', 0, 'Olvidé mi salida.');
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedId', $first->id)
            ->where('detail.id', $first->id)
            ->where('detail.person', ['name' => 'Ana López', 'jobTitle' => 'Operadora'])
            ->where('detail.day', '2026-11-10')
            ->where('detail.items.0.reason', 'Llegué a las 9, el QR no cargaba.')
            ->where('detail.ageDays', 2)
            ->where('detail.status', 'pending')
            ->where('detail.resolvedBy', null)->where('detail.resolvedAt', null));
    });

    it('opens the day of any of its requests', function (): void {
        queued($this->ana, null, MarkType::Start, '2026-11-09 09:00', 3);
        $start = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00', 1);
        $end = queued($this->ana, null, MarkType::End, '2026-11-10 18:00');
        $this->actingAs($this->hr);

        openRequest($end->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedId', $start->id)->where('detail.id', $start->id)->has('detail.items', 2));
    });

    it('opens the one asked for, whatever its state, and the first one when it is unknown, of another company or not an id', function (): void {
        $first = queued($this->ana, null, MarkType::Start, '2026-11-09 09:00', 3);
        $second = queued($this->ana, null, MarkType::Start, '2026-11-10 09:00', 1);
        $globex = Tenant::factory()->create();
        $foreign = CorrectionRequest::factory()->create(['tenant_id' => $globex->id]);
        workIn($this->tenant);
        $this->actingAs($this->hr);

        openRequest($second->id)->assertInertia(fn (AssertableInertia $page) => $page->where('selectedId', $second->id)->where('detail.id', $second->id));
        foreach ([$foreign->id, '0b8a3a4e-0000-4000-8000-000000000000', 'ana'] as $other) {
            openRequest($other)->assertInertia(fn (AssertableInertia $page) => $page->where('selectedId', $first->id));
        }

        $second->update(['status' => CorrectionStatus::Rejected, 'resolved_by' => $this->hr->id, 'resolved_at' => now(), 'note' => 'Llegaste a las 9:20.']);
        // Resolved a moment ago, still in view: it is not on the tab of what is pending, yet it is the one shown.
        openRequest($second->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedId', $second->id)->where('detail.status', 'rejected')->where('detail.items.0.note', 'Llegaste a las 9:20.')->where('detail.effect', null)->where('detail.support', null)
            ->where('detail.resolvedBy', $this->hr->name)->where('detail.resolvedAt', '2026-11-11 12:00'));
    });

    it('has nothing in view when there is nothing to resolve', function (): void {
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('selectedId', null)->where('detail', null));
    });

    it('shows that day in the record: its marks, in local time', function (): void {
        $request = queued($this->ana, null, MarkType::End, '2026-11-10 18:00', 0, 'Olvidé mi salida.');
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('detail.day', '2026-11-10')
            ->where('detail.record', [['id' => $this->start->id, 'type' => 'start', 'time' => '09:20', 'nextDay' => false]])
            ->where('detail.id', $request->id));
    });

    it('shows a night that ends after midnight on the day kept with the request, the one it began', function (): void {
        $night = AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2026-11-09 22:00', 'America/Mexico_City')->utc()]);
        queued($this->ana, null, MarkType::End, '2026-11-10 02:00', 0, 'Olvidé mi salida.')->update(['day' => '2026-11-09']);
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page
            ->where('detail.day', '2026-11-09')
            ->where('detail.record', [['id' => $night->id, 'type' => 'start', 'time' => '22:00', 'nextDay' => false]])
            ->where('detail.items.0.requestedAt', '2026-11-10 02:00')
            ->where('detail.effect.sequenceOk', true));
    });

    it('judges all that the day asks at once, not each mark alone', function (string $leaving, bool $fits): void {
        // Monday was marked at 00:36 and 00:43 by mistake: neither new time fits without the other.
        $mark = fn (MarkType $type, string $local): AttendanceMark => AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()]);
        queued($this->ana, $mark(MarkType::Start, '2026-11-09 00:36'), MarkType::Start, '2026-11-09 08:56');
        queued($this->ana, $mark(MarkType::End, '2026-11-09 00:43'), MarkType::End, $leaving);
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.sequenceOk', $fits));
    })->with(['leaving at 18:58' => ['2026-11-09 18:58', true], 'leaving at 06:58' => ['2026-11-09 06:58', false]]);

    it('says the day would stay in order with one mark added or moved', function (string $type, string $local, bool $correcting): void {
        queued($this->ana, $correcting ? $this->start : null, MarkType::from($type), $local);
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.sequenceOk', true));
    })->with(['the end that was forgotten' => ['end', '2026-11-10 18:00', false], 'a start moved' => ['start', '2026-11-10 09:00', true]]);

    it('says the approval would be refused when it leaves the day out of order', function (): void {
        // An end before the start of the same day, and an end with no start at all.
        queued($this->ana, null, MarkType::End, '2026-11-10 08:00', 2);
        queued($this->ana, null, MarkType::End, '2026-11-08 18:30', 1);
        $this->actingAs($this->hr);

        $page = openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.sequenceOk', false));
        $second = $page->viewData('page')['props']['requests']['data'][1]['id'];
        openRequest($second)->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.sequenceOk', false));
    });

    it('lists the answered weeks the approval would reopen, confirmed or disputed, by their Monday', function (string $answer): void {
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        WeeklyConfirmation::factory()->{$answer}()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-09']);
        WeeklyConfirmation::factory()->confirmed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-02']);
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.reopensWeeks', ['2026-11-09']));
    })->with(['confirmed', 'disputed']);

    it('reopens nothing when the week was not confirmed', function (): void {
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        WeeklyConfirmation::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'week_start' => '2026-11-09']);
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.reopensWeeks', []));
    });

    it('says how the day is counted: with no schedule, or a rest day', function (): void {
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.noSchedule', true)->where('detail.effect.restDay', false));

        // Tuesday 10 November is the day of the request: a rest day of Ana's schedule.
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'minutes_by_weekday' => [1 => 480, 2 => 0, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0]]);
        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.noSchedule', false)->where('detail.effect.restDay', true));

        AttendanceSchedule::query()->where('employee_id', $this->ana->id)->update(['minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0]]);
        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.restDay', false));
    });

    it('says how the day is counted by the schedule in effect that day, not by another that began before or after', function (): void {
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr);
        // Tuesday 10 November: a working day from the 12th on (created first on purpose), a rest day before it.
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'valid_from' => '2026-11-12', 'minutes_by_weekday' => [1 => 480, 2 => 480, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0]]);
        AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'minutes_by_weekday' => [1 => 480, 2 => 0, 3 => 480, 4 => 480, 5 => 480, 6 => 0, 7 => 0]]);

        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.noSchedule', false)->where('detail.effect.restDay', true));

        AttendanceSchedule::query()->where('valid_from', '2026-11-12')->update(['valid_from' => '2026-11-10']);
        openRequest()->assertInertia(fn (AssertableInertia $page) => $page->where('detail.effect.restDay', false));
    });

    it('keeps the detail free of positions and devices', function (): void {
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr);

        $content = openRequest()->getContent();

        expect($content)->not->toContain('19.4327')->not->toContain('latitude')->not->toContain('accuracy')->not->toContain('distance')->not->toContain('credential_id');
    });

    it('reads the request in view in the same queries whatever the people and requests of the page', function (): void {
        foreach (range(1, 5) as $day) {
            queued(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]), null, MarkType::Start, '2026-11-10 09:00', $day);
        }
        queued($this->ana, $this->start, MarkType::End, '2026-11-10 18:00');
        $this->actingAs($this->hr);

        $this->expectsDatabaseQueryCount(QUEUE_QUERIES);
        openRequest();
    });

    it('reads a day of several marks in the same queries, two more only for correcting any: their marks, to preview and to judge', function (): void {
        $out = AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::BreakStart, 'marked_at' => CarbonImmutable::parse('2026-11-10 13:00', 'America/Mexico_City')->utc()]);
        queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00', 1);
        queued($this->ana, $out, MarkType::BreakStart, '2026-11-10 13:30', 1);
        queued($this->ana, null, MarkType::BreakEnd, '2026-11-10 14:00', 1);
        queued($this->ana, null, MarkType::End, '2026-11-10 18:00');
        $this->actingAs($this->hr);

        $this->expectsDatabaseQueryCount(QUEUE_QUERIES + 2);
        openRequest();
    });
});

describe('resolving', function (): void {
    it('lets RH approve with an optional note, with a toast, back to the queue', function (): void {
        $request = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr);

        $this->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $request->id, 'approve' => true]]])
            ->assertRedirect(queueUrl())
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Solicitud aprobada. La marca quedó corregida.']);

        expect($request->fresh())->status->toBe(CorrectionStatus::Approved)->resolved_by->toBe($this->hr->id)->note->toBeNull();
    });

    it('lets RH reject with a note of 5 characters, in Spanish when it is missing', function (): void {
        $request = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs($this->hr);

        $this->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), [...['decisions' => [['id' => $request->id, 'approve' => false]]], 'note' => 'No.'])->assertSessionHasErrors(['note' => 'El campo nota debe tener al menos 5 caracteres.']);
        expect($request->fresh()?->status)->toBe(CorrectionStatus::Pending);

        $this->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), [...['decisions' => [['id' => $request->id, 'approve' => false]]], 'note' => 'Llegaste a las 9:20.'])
            ->assertRedirect(queueUrl())
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Solicitud rechazada. La persona verá tu nota.']);
        expect($request->fresh())->status->toBe(CorrectionStatus::Rejected)->note->toBe('Llegaste a las 9:20.');
    });

    it('tells RH what to do when the approval would leave the day out of order, keeping the request pending', function (): void {
        $request = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->plant->id, 'type' => MarkType::End, 'marked_at' => CarbonImmutable::parse('2026-11-10 08:00', 'America/Mexico_City')->utc()]);
        $this->actingAs($this->hr);

        $this->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $request->id, 'approve' => true]]])
            ->assertRedirect(queueUrl())
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Con esa hora el día queda en desorden (una salida antes de su entrada o una entrada con otra abierta). Rechaza la solicitud o pide a la persona otra hora.']);

        expect($request->fresh()?->status)->toBe(CorrectionStatus::Pending);
    });

    it('tells RH a request was already resolved', function (string $action): void {
        $request = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $request->update(['status' => CorrectionStatus::Rejected, 'resolved_by' => $this->hr->id, 'resolved_at' => now(), 'note' => 'Llegaste a las 9:20.']);
        $this->actingAs($this->hr);

        $this->from(queueUrl())->post(route('tenant.attendance.corrections.resolve', 'acme'), [...['decisions' => [['id' => $request->id, 'approve' => $action === 'approve']]], 'note' => 'Revisado otra vez.'])
            ->assertSessionHas('inertia.flash_data.toast', ['type' => 'error', 'message' => 'Esta solicitud ya se resolvió.']);

        expect($request->fresh()?->status)->toBe(CorrectionStatus::Rejected);
    })->with(['approve', 'reject']);

    it('does not let a viewer resolve', function (string $action): void {
        $request = queued($this->ana, $this->start, MarkType::Start, '2026-11-10 09:00');
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

        $this->post(route('tenant.attendance.corrections.resolve', 'acme'), [...['decisions' => [['id' => $request->id, 'approve' => $action === 'approve']]], 'note' => 'Llegaste a las 9:20.'])->assertForbidden();

        expect($request->fresh()?->status)->toBe(CorrectionStatus::Pending);
    })->with(['approve', 'reject']);

    it('answers 404 to a request of another company, by its URL', function (string $action): void {
        $globex = Tenant::factory()->create();
        $foreign = CorrectionRequest::factory()->create(['tenant_id' => $globex->id]);
        workIn($this->tenant);
        $this->actingAs($this->hr);

        $this->post(route('tenant.attendance.corrections.resolve', 'acme'), ['decisions' => [['id' => $foreign->id, 'approve' => $action === 'approve']], 'note' => 'Llegaste a las 9:20.'])->assertNotFound();

        expect(CorrectionRequest::query()->withoutGlobalScopes()->find($foreign->id)?->status)->toBe(CorrectionStatus::Pending);
    })->with(['approve', 'reject']);
});
