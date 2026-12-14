<?php

declare(strict_types=1);

namespace Database\Seeders\Demo\Stories;

use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Actions\DecideAsManager;
use App\Modules\Expenses\Actions\MarkPaid;
use App\Modules\Expenses\Actions\ReleaseAdvance;
use App\Modules\Expenses\Actions\ReviewLine;
use App\Modules\Expenses\Actions\SaveCategory;
use App\Modules\Expenses\Actions\SaveCenters;
use App\Modules\Expenses\Actions\SavePolicy;
use App\Modules\Expenses\Actions\SaveSettings;
use App\Modules\Expenses\Actions\SubmitProof;
use App\Modules\Expenses\Actions\SubmitRequest;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\RequestDraft;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\PolicyScope;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use Carbon\CarbonImmutable;
use Database\Seeders\Demo\DemoClock;
use Database\Seeders\Demo\DemoContext;
use Database\Seeders\Demo\DemoRoster;
use Database\Seeders\Demo\DemoStory;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use LogicException;

/**
 * Gastos: every center has it, under one policy for the whole company, and there is something in every tab of accounting:
 * a reimbursement paid and an advance settled to the cent, a reimbursement to pay, an advance in review with one receipt
 * accepted, one given for a trip still to come, one to release and two with their manager. The receipts are invoices to the
 * company (stamped, each with a UUID of its own on every prepare) and photos of tickets. The owner decides as accounting,
 * as the module lets him when nobody else does. The SAT is never asked about these made-up invoices: they stay «no
 * consultado».
 */
final readonly class ExpensesStory implements DemoStory
{
    /** Each category's most per line, in cents; the starter categories come with the settings, the parts one is added. */
    private const array CAPS = [
        'Hospedaje' => 2_500_00,
        'Alimentos' => 1_500_00,
        'Transporte' => 3_000_00,
        'Casetas y gasolina' => 1_500_00,
        self::PARTS => 2_500_00,
    ];

    private const string PARTS = 'Refacciones y consumibles';

    /**
     * Who issues the invoices, by category: RFC, name, product key (c_ClaveProdServ) and unit (c_ClaveUnidad).
     *
     * @var array<string, array{string, string, string, string}>
     */
    private const array ISSUERS = [
        'Hospedaje' => ['HCB081114QF3', 'HOTEL CAMINO DEL BAJIO SA DE CV', '90111800', 'E48'],
        'Alimentos' => ['RLP130506KM8', 'RESTAURANTE LA PARROQUIA DE SAN JUAN SA DE CV', '90101501', 'E48'],
        'Transporte' => ['AOM970212TR5', 'AUTOBUSES DE OCCIDENTE Y MONTERREY SA DE CV', '78111802', 'E48'],
        'Casetas y gasolina' => ['GBE150921HN2', 'GASOLINERA BAJIO EXPRESS SA DE CV', '15101514', 'LTR'],
        self::PARTS => ['HIQ050817PL6', 'HIDRAULICA INDUSTRIAL DE QUERETARO SA DE CV', '40141700', 'H87'],
    ];

    public function __construct(
        private SaveSettings $settings,
        private SaveCategory $category,
        private SavePolicy $policy,
        private SaveCenters $centers,
        private SubmitRequest $submit,
        private DecideAsManager $decide,
        private ReleaseAdvance $release,
        private AddProofLine $addProof,
        private SubmitProof $submitProof,
        private ReviewLine $review,
        private MarkPaid $markPaid,
    ) {}

    public function tell(DemoContext $context): void
    {
        // In production the SAT is asked about every invoice attached: never about these made-up ones (AttachReceipt reads the
        // switch as it attaches, and is the only one that queues the check). Put back however the story ends.
        $asksSat = config('expenses.sat_enabled');
        config()->set('expenses.sat_enabled', false);

        File::ensureDirectoryExists(self::uploads());

        try {
            $this->story($context);
        } finally {
            config()->set('expenses.sat_enabled', $asksSat);
            File::deleteDirectory(self::uploads());
        }
    }

    private function story(DemoContext $context): void
    {
        $accounting = Decider::owner($context->owner->id);

        DemoClock::at('-60 days', function () use ($context): void {
            $this->settings->handle(1, null, 3, 10, false, true, null);
            $this->category->handle(self::PARTS, ['4014']);
            $caps = array_combine(array_map($this->categoryId(...), array_keys(self::CAPS)), self::CAPS);
            $this->policy->handle('Viajes y gastos de operación', PolicyScope::Default, null, null, 500_00, $caps);
            $this->centers->handle(array_map($context->center(...), array_keys(DemoRoster::CENTERS)));
        });

        // Paid: the head of sales took a client to lunch in Celaya and drove there.
        $lunch = DemoClock::at('-40 days', fn (): ExpenseRequest => $this->ask('sales-head', RequestKind::Reimbursement, 'Visita a Grupo Automotriz del Centro en Celaya: comida con su equipo de compras', -41, -41, [
            $this->invoiced('Alimentos', 1_286_40, -41, 'Comida con el equipo de compras del cliente'),
            $this->invoiced('Casetas y gasolina', 932_50, -41, 'Gasolina, Querétaro–Celaya y regreso'),
        ]));
        DemoClock::at('-39 days', fn () => $this->approve($lunch));
        DemoClock::at('-37 days', fn () => $this->accept($lunch, $accounting));
        DemoClock::at('-35 days', fn () => $this->markPaid->handle($lunch->id, $accounting));

        // Settled to the cent: the head of quality audited the steel supplier in San Luis Potosí.
        $audit = $this->advance('quality-head', 'Auditoría al proveedor de lámina en San Luis Potosí', -29, -28, ['Hospedaje' => 2_400_00, 'Alimentos' => 1_400_00, 'Casetas y gasolina' => 1_000_00], -33, -32, -31, $accounting);
        DemoClock::at('-27 days', fn () => $this->prove($audit, [
            $this->invoiced('Hospedaje', 2_436_00, -28, 'Dos noches'),
            $this->invoiced('Alimentos', 1_184_50, -28, 'Comidas de la auditoría'),
            $this->invoiced('Casetas y gasolina', 1_179_50, -28, 'Gasolina y casetas, ida y vuelta'),
        ]));
        DemoClock::at('-25 days', fn () => $this->accept($audit, $accounting));

        // To pay: a sales executive of Monterrey visited clients in Apodaca.
        $visit = DemoClock::at('-9 days', fn (): ExpenseRequest => $this->ask($this->staff('monterrey', 'Ejecutivo de ventas'), RequestKind::Reimbursement, 'Visita a clientes del parque industrial de Apodaca', -10, -10, [
            $this->ticket('Transporte', 286_00, -10, 'Taxi de la sucursal al parque industrial', 'TAXI SEGURO APODACA'),
            $this->invoiced('Alimentos', 742_30, -10, 'Comida con el cliente'),
        ]));
        DemoClock::at('-8 days', fn () => $this->approve($visit));
        DemoClock::at('-6 days', fn () => $this->accept($visit, $accounting));

        // In review: the head of maintenance took a course in Monterrey; one receipt accepted, two to look at.
        $course = $this->advance('maintenance-head', 'Curso de certificación en hidráulica industrial en Monterrey', -14, -11, ['Hospedaje' => 2_400_00, 'Alimentos' => 1_200_00, 'Transporte' => 1_350_00], -18, -17, -16, $accounting);
        DemoClock::at('-9 days', fn () => $this->prove($course, [
            $this->invoiced('Hospedaje', 2_320_00, -11, 'Dos noches junto al centro de capacitación'),
            $this->invoiced('Transporte', 1_350_00, -14, 'Autobús Querétaro–Monterrey, viaje redondo'),
            $this->ticket('Alimentos', 486_00, -12, 'Comidas del curso', 'FONDA DOÑA LUPE'),
        ]));
        DemoClock::at('-7 days', fn () => $this->accept($course, $accounting, 1));

        // Given, for a trip still to come: a sales executive goes to the suppliers' fair in Guadalajara.
        $this->advance($this->staff('offices', 'Ejecutivo de ventas'), 'Expo Proveedores Automotriz en Guadalajara', 2, 4, ['Hospedaje' => 2_450_00, 'Alimentos' => 1_100_00, 'Transporte' => 2_800_00], -4, -3, -2, $accounting);

        // To release: the head of transport sends two trucks on an extra route to Saltillo.
        $this->advance('transport-head', 'Ruta extraordinaria a Saltillo con dos unidades', 1, 2, ['Casetas y gasolina' => 1_480_00, 'Alimentos' => 960_00], -2, -1);

        // With their manager: parts bought in a hurry for a press, and the head of IT's trip to wire the Monterrey branch.
        DemoClock::at('0 days', fn (): ExpenseRequest => $this->ask($this->staff('plant', 'Técnico de mantenimiento'), RequestKind::Reimbursement, 'Compra urgente de refacciones para la prensa 3', 0, 0, [
            $this->invoiced(self::PARTS, 1_873_44, 0, 'Válvula direccional y empaques para la prensa 3'),
        ]));
        $this->advance('it-head', 'Instalación de la red y los checadores de la Sucursal Monterrey', 6, 8, ['Transporte' => 2_900_00, 'Hospedaje' => 2_200_00], 0);
    }

    /**
     * An advance asked `$askedOn` days from today for a trip between `$from` and `$to`, approved by its manager on `$approvedOn`
     * and given by accounting on `$releasedOn`; a null day stops it there.
     *
     * @param  array<string, int>  $estimates  cents by category name
     */
    private function advance(string $person, string $reason, int $from, int $to, array $estimates, int $askedOn, ?int $approvedOn = null, ?int $releasedOn = null, ?Decider $accounting = null): ExpenseRequest
    {
        $lines = array_map(fn (string $category, int $cents): LineDraft => new LineDraft($this->categoryId($category), $cents), array_keys($estimates), $estimates);
        $request = DemoClock::at("{$askedOn} days", fn (): ExpenseRequest => $this->ask($person, RequestKind::Advance, $reason, $from, $to, $lines));

        if ($approvedOn !== null) {
            DemoClock::at("{$approvedOn} days", fn () => $this->approve($request));
        }

        if ($releasedOn !== null && $accounting !== null) {
            DemoClock::at("{$releasedOn} days", fn () => $this->release->handle($request->id, $accounting));
        }

        return $request;
    }

    /**
     * @param  string  $person  a roster key, or an employee id already read
     * @param  list<LineDraft>  $lines
     */
    private function ask(string $person, RequestKind $kind, string $reason, int $from, int $to, array $lines): ExpenseRequest
    {
        $employeeId = Str::isUuid($person) ? $person : DemoRoster::employeeId($person);

        return $this->submit->handle(new RequestDraft($employeeId, $kind, $reason, null, self::day($from), self::day($to), $lines));
    }

    /** Its manager approves it: whoever holds its step now (the chain skips one who is away). */
    private function approve(ExpenseRequest $request): void
    {
        $manager = $request->refresh()->approver_employee_id ?? throw new LogicException('The demo request has no manager to approve it.');
        $this->decide->handle($request->id, true, Decider::manager($manager));
    }

    /** @param  list<LineDraft>  $lines  what the person spent of the advance, sent from their portal */
    private function prove(ExpenseRequest $advance, array $lines): void
    {
        foreach ($lines as $line) {
            $this->addProof->handle($advance->id, $advance->employee_id, $line);
        }

        $this->submitProof->handle($advance->id, $advance->employee_id);
    }

    /** Accounting accepts the receipts of the request, the first `$count` of them or all. */
    private function accept(ExpenseRequest $request, Decider $accounting, ?int $count = null): void
    {
        $lines = ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Actual)->orderBy('created_at')->orderBy('id')->get();

        foreach ($lines->take($count ?? $lines->count()) as $line) {
            $this->review->handle($line->id, true, $accounting, null);
        }
    }

    /** What was spent with its stamped invoice to the company, for exactly its total. */
    private function invoiced(string $category, int $cents, int $spentOn, string $description): LineDraft
    {
        [$rfc, $name, $key, $unit] = self::ISSUERS[$category];
        $subtotal = intdiv($cents * 100 + 58, 116);
        $tax = $cents - $subtotal;
        $date = self::day($spentOn)->format('Y-m-d');
        $pesos = fn (int $amount): string => number_format($amount / 100, 2, '.', '');
        $uuid = mb_strtoupper(Str::uuid()->toString());
        // Every center of the demo bills to the company's RFC.
        $receiver = OrganizationStory::RFC;
        $xml = <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <cfdi:Comprobante xmlns:cfdi="http://www.sat.gob.mx/cfd/4" xmlns:tfd="http://www.sat.gob.mx/TimbreFiscalDigital" Version="4.0" Serie="A" Folio="{$subtotal}" Fecha="{$date}T13:20:00" FormaPago="04" NoCertificado="30001000000500003416" SubTotal="{$pesos($subtotal)}" Moneda="MXN" Total="{$pesos($cents)}" TipoDeComprobante="I" Exportacion="01" MetodoPago="PUE" LugarExpedicion="76000" Sello="ZGVtbw==" Certificado="ZGVtbw==">
              <cfdi:Emisor Rfc="{$rfc}" Nombre="{$name}" RegimenFiscal="601"/>
              <cfdi:Receptor Rfc="{$receiver}" Nombre="MANUFACTURAS ALBA DEL BAJIO" DomicilioFiscalReceptor="76120" RegimenFiscalReceptor="601" UsoCFDI="G03"/>
              <cfdi:Conceptos>
                <cfdi:Concepto ClaveProdServ="{$key}" Cantidad="1" ClaveUnidad="{$unit}" Descripcion="{$description}" ValorUnitario="{$pesos($subtotal)}" Importe="{$pesos($subtotal)}" ObjetoImp="02">
                  <cfdi:Impuestos>
                    <cfdi:Traslados>
                      <cfdi:Traslado Base="{$pesos($subtotal)}" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="{$pesos($tax)}"/>
                    </cfdi:Traslados>
                  </cfdi:Impuestos>
                </cfdi:Concepto>
              </cfdi:Conceptos>
              <cfdi:Impuestos TotalImpuestosTrasladados="{$pesos($tax)}">
                <cfdi:Traslados>
                  <cfdi:Traslado Base="{$pesos($subtotal)}" Impuesto="002" TipoFactor="Tasa" TasaOCuota="0.160000" Importe="{$pesos($tax)}"/>
                </cfdi:Traslados>
              </cfdi:Impuestos>
              <cfdi:Complemento>
                <tfd:TimbreFiscalDigital Version="1.1" UUID="{$uuid}" FechaTimbrado="{$date}T13:21:00" RfcProvCertif="SPR190613I52" SelloCFD="ZGVtbw==" NoCertificadoSAT="30001000000500003456" SelloSAT="ZGVtbw=="/>
              </cfdi:Complemento>
            </cfdi:Comprobante>
            XML;

        return new LineDraft($this->categoryId($category), $cents, self::day($spentOn), $description, xml: self::upload("{$uuid}.xml", $xml));
    }

    /** What was spent with only the photo of its ticket: not deductible, under the policy's cap without invoice. */
    private function ticket(string $category, int $cents, int $spentOn, string $description, string $merchant): LineDraft
    {
        $image = imagecreatetruecolor(360, 480) ?: throw new LogicException('GD cannot draw the ticket of the demo.');
        imagefill($image, 0, 0, imagecolorallocate($image, 250, 248, 240) ?: 0);
        $ink = imagecolorallocate($image, 40, 40, 40) ?: 0;

        foreach ([$merchant, self::day($spentOn)->format('d/m/Y').'  13:42', '', $description, '', 'TOTAL  $'.number_format($cents / 100, 2), '', 'GRACIAS POR SU VISITA'] as $row => $text) {
            imagestring($image, 4, 24, 40 + 36 * $row, Str::ascii($text), $ink);
        }

        $photo = self::upload(Str::uuid().'.jpg', '');
        imagejpeg($image, $photo, 85);

        return new LineDraft($this->categoryId($category), $cents, self::day($spentOn), $description, photo: $photo);
    }

    private function categoryId(string $name): string
    {
        return ExpenseCategory::query()->whereNull('archived_at')->where('name', $name)->first(['id'])->id ?? throw new LogicException("The demo has no [{$name}] category.");
    }

    /** The first person of the center in that position outside the door, whose id stays the same on every prepare. */
    private function staff(string $center, string $position): string
    {
        foreach (DemoRoster::people() as $person) {
            if ($person->centerKey === $center && $person->position === $position && ! $person->reservedForDoor) {
                return DemoRoster::employeeId($person->key);
            }
        }

        throw new LogicException("The demo has no {$position} in [{$center}].");
    }

    /** Where the person's uploads wait while the story is told: what the portal would have received. */
    private static function uploads(): string
    {
        return sys_get_temp_dir().'/demo-expenses-'.getmypid();
    }

    private static function upload(string $name, string $contents): string
    {
        File::put($path = self::uploads().'/'.$name, $contents);

        return $path;
    }

    private static function day(int $offset): CarbonImmutable
    {
        return CarbonImmutable::now(DemoClock::TIMEZONE)->startOfDay()->addDays($offset);
    }
}
