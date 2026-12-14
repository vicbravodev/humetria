<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * La lógica de un módulo entra a la mutación semanal (docs/testing.md, «Convención»): toda clase concreta de Actions,
 * Support, Listeners o Jobs la declara algún test en mutates(), o está aquí con su razón. Sin esta guardia la regla
 * dependía de acordarse, y las clases nuevas la cumplían cada vez menos (86 % a fines de octubre, 68 % a fines de
 * noviembre de 2026).
 */

/** @return array<string, string> the short-name suffixes whose classes only shape what a page or a text shows, with why */
function mutationExemptSuffixes(): array
{
    return [
        'Pages' => 'Arma las props de las páginas de Inertia: sus tests de página fijan lo que se ve, y la lógica que decide vive en Actions y Support con nombre propio.',
        'Page' => 'Arma las props de una página de Inertia (igual que Pages).',
        'Template' => 'Texto fijo de un documento: lo fijan los tests del documento, no hay decisión que mutar.',
    ];
}

/** @return array<string, list<string>> the classes left out of the mutation, by why */
function mutationExemptClasses(): array
{
    return [
        'Adaptador a un servicio externo (red, DNS, disco): sus tests usan el fake del contrato, y mutarlo exigiría la red.' => [
            'App\Modules\Sso\Support\DnsDomainOwnership',
            'App\Modules\Sso\Support\DnsHostAddresses',
        ],
        'Lista fija de preguntas de la revisión de calidad de Humi: la lógica que las usa se muta en QualityAssistant.' => [
            'App\Modules\Assistant\Support\QualityQuestions',
        ],
        'Las plantillas de inicio de Encuestas, texto fijo en código: HumetriaTemplatesTest fija su forma y que cada una vale en su modo.' => [
            'App\Modules\Surveys\Support\Templates\HumetriaTemplates',
        ],
        'Arma las rutas del panel a las que enlazan las respuestas, sin decidir nada: los tests de cada herramienta fijan el enlace.' => [
            'App\Modules\Assistant\Support\PanelLinks',
        ],
        'DTO o valor de solo constructor: no decide nada, lo arma y lo lee lógica que sí se muta.' => [
            'App\Modules\WorkerAccess\Support\AppRegistration',
            'App\Modules\Attendance\Support\MarkScene',
            'App\Modules\Campaigns\Support\OpenedSurvey',
            'App\Modules\Complaints\Support\ChannelSettings',
            'App\Modules\Complaints\Support\ComplaintInput',
            'App\Modules\Complaints\Support\OpenedChannel',
            'App\Modules\Complaints\Support\Receipt',
            'App\Modules\Demos\Support\AdmissionResult',
            'App\Modules\Disclosure\Support\PolicyFact',
            'App\Modules\Disclosure\Support\PublicChannel',
            'App\Modules\Disclosure\Support\PublicMeasure',
            'App\Modules\Disclosure\Support\Requirement',
            'App\Modules\Disclosure\Support\ResultsFact',
            'App\Modules\Billing\Support\UnitCost',
            'App\Modules\Engagement\Support\Results\CutGroups',
            'App\Modules\Engagement\Support\Results\Delta',
            'App\Modules\Engagement\Support\Results\DriverResult',
            'App\Modules\Engagement\Support\Results\GroupSummary',
            'App\Modules\Engagement\Support\Results\ItemResult',
            'App\Modules\Engagement\Support\Results\RecommendationResult',
            'App\Modules\Engagement\Support\Results\ResponseRow',
            'App\Modules\Engagement\Support\Results\Wave',
            'App\Modules\Instruments\Support\Nom035\ScoringTable',
            'App\Modules\Recruitment\Support\ApplicantData',
            'App\Modules\Recruitment\Support\CareersPageChanges',
            'App\Modules\Recruitment\Support\StoredFile',
            'App\Modules\Recruitment\Support\VacancyPlace',
            'App\Modules\Results\Support\SuppressionResult',
            'App\Modules\Seating\Support\ComplianceRow',
            'App\Modules\Telework\Support\CenterFacts',
            'App\Modules\Telework\Support\ComplianceRow',
            'App\Modules\Telework\Support\OpenedPortal',
            'App\Modules\Tenancy\Support\Nom035Facts',
            'App\Modules\WorkerAccess\Support\OpenSession',
            'App\Modules\WorkerAccess\Support\PortalPerson',
        ],
        'Catálogos fijos del SAT (régimen fiscal y uso del CFDI): validar el código lo fijan los tests de AccountRules, que sí se muta, y mutar cada renglón del catálogo no mide ninguna decisión.' => [
            'App\Modules\Billing\Support\SatCatalogs',
        ],
        'Lista fija de las herramientas de las que habla un artículo: la regla que la lee (una herramienta que no está, un artículo inválido) se muta en ArticleParser.' => [
            'App\Modules\Blog\Support\BlogTools',
        ],
        'Texto fijo de un documento (como los que terminan en Template): lo fijan los tests del documento, no hay decisión que mutar.' => [
            'App\Modules\Complaints\Support\ProcedureModel',
        ],
        'Dibuja con una librería instalada (el QR con bacon/bacon-qr-code), sin decidir nada: la página que lo muestra fija que llega la imagen.' => [
            'App\Modules\Demos\Support\QrCode',
            'App\Modules\Organization\Support\QrImage',
            'App\Modules\WorkerAccess\Support\AccessQr',
        ],
        'Transcripción fija de la norma (la edición del DOF, las cinco opciones de respuesta): la fijan los tests contra el texto de referencia, y no hay decisión que mutar.' => [
            'App\Modules\Instruments\Support\Nom035\Likert',
            'App\Modules\Instruments\Support\Nom037\Nom037',
        ],
        'Candado de Postgres (pg_advisory_xact_lock) que solo se nota con dos transacciones a la vez: un test de un solo proceso no puede medir si se quita, y no decide nada.' => [
            'App\Modules\Expenses\Support\PersonLock',
            'App\Modules\Expenses\Support\RequestLock',
            'App\Modules\Leave\Support\EmployeeLock',
        ],
        'Doble del verificador del SAT para las pruebas (FakeCfdiVerifier): contesta lo que el test le guiona, no decide nada de la app; la lógica que lo usa se muta en VerifyCfdi.' => [
            'App\Modules\Expenses\Support\FakeCfdiVerifier',
        ],
        'Texto fijo del aviso de privacidad que la persona lee antes de contestar en su portal: el test del portal fija que llega, y no hay decisión que mutar.' => [
            'App\Modules\Seating\Support\PrivacyNotice',
        ],
        'Lista fija de los incisos de la Quinta disposición (A a J) con su nombre corto: la regla que la usa (un inciso que no existe se rechaza) la fijan los tests de los documentos, y mutar cada renglón no mide ninguna decisión.' => [
            'App\Modules\Seating\Support\QuintaIncisos',
        ],
        'Revisión del contador de la passkey que a propósito no revisa nada (la firma diferida de una marca sin conexión): su método está vacío y no hay código que mutar; WorkerSignaturesTest fija que la misma firma se acepta dos veces.' => [
            'App\Modules\WorkerAccess\Support\IgnoreCounter',
        ],
    ];
}

/** @return list<string> the concrete classes of Actions, Support, Listeners and Jobs of every module */
function mutationLogicClasses(): array
{
    $classes = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/app/Modules', FilesystemIterator::SKIP_DOTS)) as $file) {
        $path = (string) $file;
        $source = (string) file_get_contents($path);

        if (preg_match('#/app/Modules/\w+/(Actions|Support|Listeners|Jobs)/.+\.php$#', $path) !== 1 || preg_match('/^(final |readonly )*class \w+/m', $source) !== 1) {
            continue;
        }

        $classes[] = 'App\\'.str_replace('/', '\\', substr($path, strlen(dirname(__DIR__, 2).'/app/'), -strlen('.php')));
    }

    sort($classes);

    return $classes;
}

/** @return list<string> every class a test declares in mutates() (scripts/mutation-classes.php) */
function mutationDeclaredClasses(): array
{
    $process = new Process([PHP_BINARY, 'scripts/mutation-classes.php', 'tests'], dirname(__DIR__, 2));
    $process->mustRun();

    return array_values(array_filter(explode("\n", $process->getOutput())));
}

/** Whether mutates() reaches the class: it compares by prefix, so mutates(Foo::class) also mutates FooBar. */
/** @param  list<string>  $mutated */
function mutationReaches(string $class, array $mutated): bool
{
    foreach ($mutated as $declared) {
        if (str_starts_with($class, $declared)) {
            return true;
        }
    }

    return false;
}

function mutationExemptBySuffix(string $class): bool
{
    $short = substr((string) strrchr($class, '\\'), 1);

    foreach (array_keys(mutationExemptSuffixes()) as $suffix) {
        if (str_ends_with($short, $suffix)) {
            return true;
        }
    }

    return false;
}

it('puts the logic of every module under the weekly mutation, or says why not', function (): void {
    $mutated = mutationDeclaredClasses();
    $exempt = array_merge(...array_values(mutationExemptClasses()));
    $missing = array_values(array_filter(mutationLogicClasses(), fn (string $class): bool => ! mutationReaches($class, $mutated) && ! mutationExemptBySuffix($class) && ! in_array($class, $exempt, true)));

    expect($missing)->toBe([], "Ningún test declara mutates() de estas clases. Declara mutates(Clase::class) en el test que las prueba (la convención de la mutación, arriba) o agrega su razón en mutationExemptClasses():\n".implode("\n", $missing));
});

it('exempts only classes that exist and that no test mutates already', function (): void {
    $mutated = mutationDeclaredClasses();
    $classes = mutationLogicClasses();

    foreach (array_merge(...array_values(mutationExemptClasses())) as $class) {
        expect($class)->toBeIn($classes, "{$class} no existe: quítala de mutationExemptClasses().")
            ->and(mutationReaches($class, $mutated))->toBeFalse("{$class} ya está en la mutación: quítala de mutationExemptClasses().");
    }
});
