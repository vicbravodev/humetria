<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Attendance\Actions\AuditReport;
use App\Modules\Attendance\Actions\PurgeReportPdfs;
use App\Modules\Attendance\Actions\RequestReportPdf;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\ReportPdfStatus;
use App\Modules\Attendance\Http\Controllers\ReportController;
use App\Modules\Attendance\Http\Controllers\ReportPdfController;
use App\Modules\Attendance\Jobs\PrepareReportPdf;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\ReportPdf;
use App\Modules\Attendance\Notifications\ReportPdfReady;
use App\Modules\Attendance\Support\AuthorityJson;
use App\Modules\Attendance\Support\AuthorityPdf;
use App\Modules\Attendance\Support\PrintableReport;
use App\Modules\Attendance\Support\ReportPages;
use App\Modules\Attendance\Support\ReportPdfs;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Smalot\PdfParser\Parser;

mutates(RequestReportPdf::class, PrepareReportPdf::class, PurgeReportPdfs::class, ReportPdfController::class, AuthorityPdf::class, ReportPdfs::class, ReportPdfReady::class, ReportController::class, ReportPages::class, AuditReport::class, PrintableReport::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-02-01 18:00:00', 'UTC'));
    config(['filesystems.attendance_report_files' => 'report-files']);
    Storage::fake('report-files');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Autopartes Acme, S.A. de C.V.', 'trade_name' => 'Acme', 'rfc' => 'AAC010101AB1', 'employer_registration' => 'Y5412345101']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López', 'job_title' => 'Operadora']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** The poll of the report page while a PDF is prepared: what every panel page reads (the person, the company, the membership and its permissions), the center, and the PDF itself; never the report. */
const PDF_POLL_QUERIES = 11;

/** A mark of `$person` at a local time of Mexico City. */
function pdfMark(Employee $person, MarkType $type, string $local): AttendanceMark
{
    return AttendanceMark::factory()->create([
        'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id, 'type' => $type,
        'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(), 'latitude' => '19.432712', 'longitude' => '-99.133298',
        'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id])->id,
    ]);
}

/** @param array<string, string> $query */
function pdfRequest(array $query = [], string $tenant = 'acme'): string
{
    return route('tenant.attendance.report.pdf', [$tenant, 'center' => test()->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10', ...$query]);
}

/** A PDF of the plant's week asked by `$by`, in `$status`, its file on the disk when ready. */
function pdfOf(mixed $by, ReportPdfStatus $status = ReportPdfStatus::Ready, ?CarbonImmutable $expiresAt = null): ReportPdf
{
    $id = (string) Str::uuid();
    $ready = $status === ReportPdfStatus::Ready
        ? ['folio' => 'AST-2027-0000ABCD', 'pages' => 2, 'digest' => str_repeat('a', 64), 'path' => 'attendance-reports/'.test()->tenant->id."/{$id}.pdf", 'expires_at' => $expiresAt ?? now()->addDay()]
        : [];
    $pdf = ReportPdf::query()->forceCreate([
        'id' => $id, 'tenant_id' => test()->tenant->id, 'work_center_id' => test()->plant->id, 'requested_by' => $by->id,
        'from' => '2027-01-04', 'to' => '2027-01-10', 'status' => $status, ...$ready,
    ]);

    if ($pdf->path !== null) {
        Storage::disk('report-files')->put($pdf->path, '%PDF-1.7 bytes');
    }

    return $pdf;
}

/** The text of a PDF, as a reader extracts it. */
function pdfText(string $bytes): string
{
    return (new Parser)->parseContent($bytes)->getText();
}

it('lives at /admin/{company}/attendance/report/pdf and /admin/{company}/attendance/report/pdf/{pdf}', function (): void {
    expect(route('tenant.attendance.report.pdf', 'acme', absolute: false))->toBe('/admin/acme/attendance/report/pdf')
        ->and(route('tenant.attendance.report.pdf.download', ['acme', 'f6a1f3a6-0c8b-4b7e-9c55-2f1f6c5e8d10'], absolute: false))->toBe('/admin/acme/attendance/report/pdf/f6a1f3a6-0c8b-4b7e-9c55-2f1f6c5e8d10');
});

describe('asking for it', function (): void {
    it('queues the PDF of a center and a period, for whoever asked, and goes back to the report', function (): void {
        Queue::fake();
        Log::spy();
        $this->actingAs($this->hr);

        $this->post(pdfRequest())->assertRedirect(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10']));

        $pdf = ReportPdf::query()->sole();
        expect($pdf->status)->toBe(ReportPdfStatus::Preparing)
            ->and($pdf->work_center_id)->toBe($this->plant->id)
            ->and($pdf->requested_by)->toBe($this->hr->id)
            ->and($pdf->from->toDateString())->toBe('2027-01-04')
            ->and($pdf->to->toDateString())->toBe('2027-01-10')
            ->and($pdf->path)->toBeNull();
        Queue::assertPushed(PrepareReportPdf::class, fn (PrepareReportPdf $job): bool => $job->tenantId === $this->tenant->id && $job->pdfId === $pdf->id);
        Log::shouldHaveReceived('info')->with('attendance.report_pdf_requested', ['pdf_id' => $pdf->id, 'work_center_id' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10'])->once();
    });

    it('asks once while the same PDF is being prepared, and again once it failed or for another period', function (): void {
        Queue::fake();
        $this->actingAs($this->hr);

        $this->post(pdfRequest());
        $this->post(pdfRequest());
        expect(ReportPdf::query()->count())->toBe(1);
        Queue::assertPushed(PrepareReportPdf::class, 1);

        ReportPdf::query()->sole()->update(['status' => ReportPdfStatus::Failed]);
        $this->post(pdfRequest());
        $this->post(pdfRequest(['to' => '2027-01-09']));

        expect(ReportPdf::query()->count())->toBe(3);
        Queue::assertPushed(PrepareReportPdf::class, 3);
    });

    it('prepares another PDF for another person of RH asking for the same period', function (): void {
        Queue::fake();
        $this->actingAs($this->hr)->post(pdfRequest());
        $this->actingAs(ownerOf($this->tenant))->post(pdfRequest());

        expect(ReportPdf::query()->count())->toBe(2);
    });

    it('refuses a period longer than the screen shows (93 days): that one is the CSV\'s and the JSON\'s', function (): void {
        Queue::fake();
        $this->actingAs($this->hr);

        $this->post(pdfRequest(['from' => '2027-01-01', 'to' => '2027-04-03']))->assertRedirect();
        $this->post(pdfRequest(['from' => '2027-01-01', 'to' => '2027-04-04']))->assertStatus(422);

        expect(ReportPdf::query()->count())->toBe(1);
    });

    it('refuses no center or no dates, in Spanish', function (): void {
        $this->actingAs($this->hr)->from(route('tenant.attendance.report', 'acme'))
            ->post(route('tenant.attendance.report.pdf', 'acme'))
            ->assertSessionHasErrors(['center' => 'Elige un centro de trabajo.', 'from' => 'El campo fecha inicial es obligatorio.']);

        expect(ReportPdf::query()->count())->toBe(0);
    });

    it('refuses a viewer and answers 404 to a union and to a center of another company', function (): void {
        Queue::fake();
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->post(pdfRequest())->assertForbidden();
        $union = Tenant::factory()->union()->create(['slug' => 'sindicato']);
        $this->actingAs(memberOf($union, TenantRole::Owner))->post(pdfRequest(tenant: 'sindicato'))->assertNotFound();
        $other = WorkCenter::factory()->for(Tenant::factory())->create();
        $this->actingAs($this->hr)->post(pdfRequest(['center' => $other->id]))->assertNotFound();

        expect(ReportPdf::query()->count())->toBe(0);
    });
});

describe('preparing it', function (): void {
    it('lays out the employer, the center and each person with their CURP, and stores it for 24 hours with its folio, pages and the digest of its data', function (): void {
        Notification::fake();
        Log::spy();
        resolve(IdentityDocuments::class)->record($this->ana->id, new IdentityDocumentsData('HEGG560427MVZRRL04', null, null));
        $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bruno Salas', 'job_title' => 'Montacarguista']);
        pdfMark($this->ana, MarkType::Start, '2027-01-05 08:00');
        pdfMark($this->ana, MarkType::End, '2027-01-05 17:30');
        pdfMark($bruno, MarkType::Start, '2027-01-06 07:00');
        pdfMark($bruno, MarkType::End, '2027-01-06 15:00');
        $pdf = pdfOf($this->hr, ReportPdfStatus::Preparing);

        PrepareReportPdf::dispatchSync($this->tenant->id, $pdf->id);

        $pdf->refresh();
        $bytes = (string) Storage::disk('report-files')->get("attendance-reports/{$this->tenant->id}/{$pdf->id}.pdf");
        $text = pdfText($bytes);
        $profile = resolve(WorkCenters::class)->profile($this->plant->id);
        $json = fopen('php://memory', 'w+b');
        AuthorityJson::write(resolve(App\Modules\Attendance\Actions\BuildAuthorityReport::class)->handle($this->plant->id, CarbonImmutable::parse('2027-01-04'), CarbonImmutable::parse('2027-01-10')), $json, $profile, CarbonImmutable::parse('2027-01-04'), CarbonImmutable::parse('2027-01-10'));
        rewind($json);

        expect($pdf->status)->toBe(ReportPdfStatus::Ready)
            ->and($pdf->path)->toBe("attendance-reports/{$this->tenant->id}/{$pdf->id}.pdf")
            ->and($pdf->folio)->toBe('AST-2027-'.strtoupper(substr(str_replace('-', '', $pdf->id), -8)))
            ->and($pdf->pages)->toBe(1)
            ->and($pdf->digest)->toBe(hash('sha256', (string) stream_get_contents($json)))
            ->and($pdf->expires_at?->toIso8601String())->toBe(now()->addDay()->toIso8601String())
            ->and($bytes)->toStartWith('%PDF-')
            ->and($text)->toContain('Registro electrónico de la jornada laboral')
            ->and($text)->toContain('LFT art. 132, fr. XXXIV')
            ->and($text)->toContain('Autopartes Acme, S.A. de C.V.')
            ->and($text)->toContain('AAC010101AB1 · Y54-12345-10-1')
            ->and($text)->toContain('Planta Norte')
            ->and($text)->toContain($pdf->folio)
            ->and($text)->toContain('Ana López')
            ->and($text)->toContain('HEGG560427MVZRRL04')
            ->and($text)->toContain('Operadora')
            ->and($text)->toContain('Bruno Salas')
            ->and($text)->toContain('Sin registrar')
            ->and($text)->toContain('08:00')
            ->and($text)->toContain('17:30')
            ->and($text)->toContain('Página 1 de 1')
            ->and($text)->toContain(substr((string) $pdf->digest, 0, 16));
        Notification::assertSentTo($this->hr, ReportPdfReady::class);
        Log::shouldHaveReceived('info')->with('attendance.report_pdf_prepared', ['pdf_id' => $pdf->id, 'pages' => 1, 'rows' => 2])->once();
    });

    it('says «Sin registro patronal» when neither the center nor the company has one, and never where a mark was taken', function (): void {
        Notification::fake();
        $this->tenant->update(['employer_registration' => null]);
        pdfMark($this->ana, MarkType::Start, '2027-01-05 08:00');
        $pdf = pdfOf($this->hr, ReportPdfStatus::Preparing);

        PrepareReportPdf::dispatchSync($this->tenant->id, $pdf->id);

        $text = pdfText((string) Storage::disk('report-files')->get((string) $pdf->refresh()->path));
        expect($text)->toContain('AAC010101AB1 · Sin registro patronal')
            ->and($text)->not->toContain('19.432712')
            ->and($text)->not->toContain('-99.133298');
    });

    it('prepares a period with no marks as a sheet that says so', function (): void {
        Notification::fake();
        $pdf = pdfOf($this->hr, ReportPdfStatus::Preparing);

        PrepareReportPdf::dispatchSync($this->tenant->id, $pdf->id);

        expect($pdf->refresh()->status)->toBe(ReportPdfStatus::Ready)
            ->and(pdfText((string) Storage::disk('report-files')->get((string) $pdf->path)))->toContain('Nadie registró jornada en este centro en el periodo.');
    });

    it('counts every page of a long report', function (): void {
        Notification::fake();
        $people = EmployeeFactory::new()->count(12)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

        foreach ($people as $person) {
            foreach (['05', '06', '07', '08'] as $day) {
                pdfMark($person, MarkType::Start, "2027-01-{$day} 08:00");
                pdfMark($person, MarkType::End, "2027-01-{$day} 17:00");
            }
        }

        $pdf = pdfOf($this->hr, ReportPdfStatus::Preparing);
        PrepareReportPdf::dispatchSync($this->tenant->id, $pdf->id);
        $pdf->refresh();

        expect($pdf->pages)->toBeGreaterThan(1)
            ->and(pdfText((string) Storage::disk('report-files')->get((string) $pdf->path)))->toContain("Página {$pdf->pages} de {$pdf->pages}");
    });

    it('does nothing to a PDF no longer being prepared, nor to one that is gone', function (): void {
        Notification::fake();
        $pdf = pdfOf($this->hr, ReportPdfStatus::Failed);

        PrepareReportPdf::dispatchSync($this->tenant->id, $pdf->id);
        PrepareReportPdf::dispatchSync($this->tenant->id, 'f6a1f3a6-0c8b-4b7e-9c55-2f1f6c5e8d10');

        expect($pdf->refresh()->status)->toBe(ReportPdfStatus::Failed)
            ->and(Storage::disk('report-files')->allFiles())->toBe([]);
        Notification::assertNothingSent();
    });

    it('marks it failed when every try failed, so the page offers to try again', function (): void {
        Log::spy();
        $pdf = pdfOf($this->hr, ReportPdfStatus::Preparing);

        (new PrepareReportPdf($this->tenant->id, $pdf->id))->failed(new RuntimeException('dompdf ran out of memory'));

        expect($pdf->refresh()->status)->toBe(ReportPdfStatus::Failed);
        Log::shouldHaveReceived('warning')->with('attendance.report_pdf_failed', ['pdf_id' => $pdf->id])->once();
    });

    it('tries three times, a minute and then five minutes apart', function (): void {
        $job = new PrepareReportPdf($this->tenant->id, 'f6a1f3a6-0c8b-4b7e-9c55-2f1f6c5e8d10');

        expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300])->and($job->timeout)->toBe(300)->and($job->failOnTimeout)->toBeTrue()
            // Its own connection and queue, one at a time: redis' retry_after (90 s) would hand a long PDF to a second worker.
            ->and($job->connection)->toBe('redis-long')->and($job->queue)->toBe('reports')
            ->and(config('horizon.defaults.supervisor-reports'))->toMatchArray(['connection' => 'redis-long', 'queue' => ['reports'], 'maxProcesses' => 1, 'timeout' => 330, 'memory' => 512])
            ->and(config('horizon.waits'))->toMatchArray(['redis-long:reports' => 600]);
    });

    it('emails whoever asked, as «tú», with the folio and where to download it, never a name of the report', function (): void {
        $pdf = pdfOf($this->hr);
        $mail = (new ReportPdfReady(resolve(App\Modules\Tenancy\Contracts\Companies::class)->current(), 'Planta Norte', 'AST-2027-0000ABCD', 'https://humetria.test/r'))->toMail($this->hr);

        expect($mail->subject)->toBe('Tu PDF del reporte para la autoridad está listo')
            ->and($mail->introLines)->toBe(['Planta Norte · folio AST-2027-0000ABCD', 'Descárgalo desde el reporte en las próximas 24 horas; después, genera otro.'])
            ->and($mail->actionText)->toBe('Ir al reporte')
            ->and($mail->actionUrl)->toBe('https://humetria.test/r')
            ->and((new ReportPdfReady(resolve(App\Modules\Tenancy\Contracts\Companies::class)->current(), 'Planta Norte', 'AST', 'u'))->via($this->hr))->toBe(['mail']);
        expect($pdf)->not->toBeNull();
    });
});

describe('downloading it', function (): void {
    it('streams a ready PDF to whoever asked for it, named after the center and the period, and audits it', function (): void {
        $pdf = pdfOf($this->hr);
        $this->actingAs($this->hr);

        $response = $this->get(route('tenant.attendance.report.pdf.download', ['acme', $pdf->id]))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=registro-jornada-planta-norte-2027-01-04-2027-01-10.pdf');

        expect($response->streamedContent())->toBe('%PDF-1.7 bytes');
        $entry = AuditEntry::query()->where('event', 'attendance.report_exported')->sole();
        expect($entry->metadata)->toEqual(['action' => 'export', 'work_center_id' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10', 'format' => 'pdf', 'folio' => 'AST-2027-0000ABCD']);
    });

    it('answers 404 to a PDF still being prepared, failed, expired, of someone else or of another company', function (): void {
        $this->actingAs($this->hr);
        $gone = fn (ReportPdf $pdf) => $this->get(route('tenant.attendance.report.pdf.download', ['acme', $pdf->id]))->assertNotFound();

        $gone(pdfOf($this->hr, ReportPdfStatus::Preparing));
        $gone(pdfOf($this->hr, ReportPdfStatus::Failed));
        $gone(pdfOf($this->hr, expiresAt: now()->subSecond()));
        $gone(pdfOf(ownerOf($this->tenant)));

        $other = Tenant::factory()->create(['slug' => 'otra']);
        workIn($other);
        $foreign = ReportPdf::query()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id, 'requested_by' => $this->hr->id, 'from' => '2027-01-04', 'to' => '2027-01-10', 'status' => ReportPdfStatus::Preparing]);
        workIn($this->tenant);
        $this->get(route('tenant.attendance.report.pdf.download', ['acme', $foreign->id]))->assertNotFound();

        expect(AuditEntry::query()->where('event', 'attendance.report_exported')->count())->toBe(0);
    });

    it('answers 404 when the file is gone from the disk', function (): void {
        $pdf = pdfOf($this->hr);
        Storage::disk('report-files')->delete((string) $pdf->path);

        $this->actingAs($this->hr)->get(route('tenant.attendance.report.pdf.download', ['acme', $pdf->id]))->assertNotFound();
    });

    it('refuses a viewer and answers 404 to a union', function (): void {
        $pdf = pdfOf($this->hr);

        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.attendance.report.pdf.download', ['acme', $pdf->id]))->assertForbidden();
        $union = Tenant::factory()->union()->create(['slug' => 'sindicato']);
        $this->actingAs(memberOf($union, TenantRole::Owner))->get(route('tenant.attendance.report.pdf.download', ['sindicato', $pdf->id]))->assertNotFound();
    });
});

describe('on the report page', function (): void {
    it('offers the three downloads of a period that fits on screen, with no PDF yet', function (): void {
        $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('jsonUrl', route('tenant.attendance.report.json', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10']))
                ->where('pdfUrl', pdfRequest())
                ->where('pdf', null));
    });

    it('shows the state of the last PDF this person asked for this center and period', function (ReportPdfStatus $status, array $expected): void {
        pdfOf($this->hr, ReportPdfStatus::Failed);
        $this->travel(1)->minutes();
        $pdf = pdfOf($this->hr, $status);

        $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10']))
            ->assertInertia(fn (Assert $page) => $page->where('pdf', [
                'status' => $status->value,
                ...$expected,
                'downloadUrl' => $status === ReportPdfStatus::Ready ? route('tenant.attendance.report.pdf.download', ['acme', $pdf->id]) : null,
            ]));
    })->with([
        'preparing' => [ReportPdfStatus::Preparing, ['folio' => null, 'pages' => null, 'expiresAt' => null]],
        'ready' => [ReportPdfStatus::Ready, ['folio' => 'AST-2027-0000ABCD', 'pages' => 2, 'expiresAt' => '2027-02-02T18:01:00+00:00']],
        'failed' => [ReportPdfStatus::Failed, ['folio' => null, 'pages' => null, 'expiresAt' => null]],
    ]);

    it('shows no PDF of someone else, of another period, or expired', function (): void {
        pdfOf(ownerOf($this->tenant));
        pdfOf($this->hr, expiresAt: now()->subSecond());
        ReportPdf::query()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'requested_by' => $this->hr->id, 'from' => '2027-01-04', 'to' => '2027-01-09', 'status' => ReportPdfStatus::Preparing]);

        $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10']))
            ->assertInertia(fn (Assert $page) => $page->where('pdf', null));
    });

    it('answers the page\'s poll with only the PDF\'s state, without reading the report again nor writing a view to the trail', function (): void {
        pdfOf($this->hr, ReportPdfStatus::Preparing);
        $this->actingAs($this->hr);
        $this->expectsDatabaseQueryCount(PDF_POLL_QUERIES);

        $response = $this->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-04', 'to' => '2027-01-10']), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
            'X-Inertia-Partial-Component' => 'attendance/report',
            'X-Inertia-Partial-Data' => 'pdf',
        ])->assertOk();

        expect($response->json('props.pdf.status'))->toBe('preparing')
            ->and($response->json('props.people'))->toBeNull()
            ->and(AuditEntry::query()->count())->toBe(0);
    });

    it('offers no PDF for a period longer than the screen, only the CSV and the JSON', function (): void {
        $this->actingAs($this->hr)->get(route('tenant.attendance.report', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-01', 'to' => '2027-04-04']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('pdfUrl', null)
                ->where('pdf', null)
                ->where('jsonUrl', route('tenant.attendance.report.json', ['acme', 'center' => $this->plant->id, 'from' => '2027-01-01', 'to' => '2027-04-04'])));
    });
});

describe('purging', function (): void {
    it('deletes the expired files and their rows of every company, and the PDFs that failed or never finished after a day', function (): void {
        Log::spy();
        $expired = pdfOf($this->hr, expiresAt: now()->subSecond());
        $fresh = pdfOf($this->hr);
        $failed = pdfOf($this->hr, ReportPdfStatus::Failed);
        $failed->forceFill(['created_at' => now()->subDay()->subSecond()])->save();
        $stuck = pdfOf($this->hr, ReportPdfStatus::Preparing);
        $stuck->forceFill(['created_at' => now()->subDay()->subSecond()])->save();
        $recent = pdfOf($this->hr, ReportPdfStatus::Preparing);
        $other = Tenant::factory()->create(['slug' => 'otra']);
        workIn($other);
        $foreign = ReportPdf::query()->create(['tenant_id' => $other->id, 'work_center_id' => WorkCenter::factory()->for($other)->create()->id, 'requested_by' => $this->hr->id, 'from' => '2027-01-04', 'to' => '2027-01-10', 'status' => ReportPdfStatus::Ready, 'folio' => 'AST-2027-0000FFFF', 'pages' => 1, 'digest' => str_repeat('b', 64), 'path' => 'attendance-reports/otra/x.pdf', 'expires_at' => now()->subMinute()]);
        Storage::disk('report-files')->put('attendance-reports/otra/x.pdf', 'x');

        $this->artisan('attendance:purge-report-pdfs')->assertSuccessful();

        expect(ReportPdf::query()->withoutGlobalScopes()->pluck('id')->sort()->values()->all())->toBe(collect([$fresh->id, $recent->id])->sort()->values()->all())
            ->and(Storage::disk('report-files')->allFiles())->toBe([(string) $fresh->path]);
        Log::shouldHaveReceived('info')->with('attendance.report_pdfs_purged', ['count' => 4])->once();
        expect([$expired->id, $failed->id, $stuck->id, $foreign->id])->toHaveCount(4);
    });

    it('runs every hour', function (): void {
        $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($event): bool => str_contains((string) $event->command, 'attendance:purge-report-pdfs'));

        expect($event?->expression)->toBe('17 * * * *');
    });
});
