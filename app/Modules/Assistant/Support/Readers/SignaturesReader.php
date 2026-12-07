<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Contracts\ToldWhereItApplies;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Tenancy\Contracts\CompanyModules;

/**
 * Firmas by their counts: the actas signed in each module, with the key or on the tablet, and the signatures each module waits
 * for. A module is told only to a company that has it and to whoever sees its area in the panel; the line, only where at
 * least one module is told. Pending while some module
 * waits for a signature, up to date when something is signed and nothing waits. Never who signed, what, nor a folio. The
 * week answered on the tablet leaves no acta, and an answer still owed for a week is Asistencia's to tell, not a signature.
 */
final readonly class SignaturesReader implements ComplianceReader, ToldWhereItApplies
{
    public function __construct(private SignatureRecords $records, private CompanyModules $modules, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $counts = $this->records->counts();
        $signed = [];
        $pending = [];

        foreach ($this->told($scope) as $prefix => $label) {
            $levels = $counts->signedByModule[$prefix] ?? ['strong' => 0, 'medium' => 0];
            $ways = array_filter([
                $levels['strong'] > 0 ? "{$levels['strong']} con su llave" : null,
                $levels['medium'] > 0 ? "{$levels['medium']} en la tableta" : null,
            ]);

            if ($ways !== []) {
                $signed[] = "{$label}, ".implode(' y ', $ways);
            }

            if (($counts->pendingByModule[$prefix] ?? 0) > 0) {
                $pending[] = "{$label}, {$counts->pendingByModule[$prefix]}";
            }
        }

        $link = $this->links->dashboard();

        if ($signed === [] && $pending === []) {
            return new ComplianceStatus('signatures', 'Firmas', 'not_applicable', 'Sin firmas', 'No hay documentos firmados ni por firmar en las áreas que ves.', $link);
        }

        $summary = implode(' ', [
            $signed === [] ? 'Aún no hay documentos firmados.' : 'Firmados: '.implode('; ', $signed).'.',
            $pending === [] ? 'Ningún documento espera firma.' : 'Por firmar: '.implode('; ', $pending).'.',
        ]);

        return $pending === []
            ? new ComplianceStatus('signatures', 'Firmas', 'up_to_date', 'Al día', $summary, $link)
            : new ComplianceStatus('signatures', 'Firmas', 'pending', 'Pendiente', $summary, $link);
    }

    public function appliesTo(AssistantScope $scope): bool
    {
        return $this->told($scope) !== [];
    }

    /**
     * The prefix of each kind of document: its name, the module of the company and what sees its area in the panel.
     *
     * @return array<string, array{string, string, string}>
     */
    private function modulesOfDocuments(): array
    {
        return [
            'disclosure' => ['Difusión', 'nom035', 'view-disclosure'],
            'telework' => ['Teletrabajo', 'nom037', 'view-telework'],
            'seating' => ['Ley Silla', 'seating', 'view-seating'],
            'leave' => ['Vacaciones', 'vacations', 'view-vacations'],
            'onboarding' => ['Ingreso', 'onboarding', 'view-onboarding'],
            'attendance' => ['Asistencia', 'attendance', 'view-attendance'],
        ];
    }

    /**
     * The modules told to the scope: those the company has and whose area the person sees, by prefix with their name.
     *
     * @return array<string, string>
     */
    private function told(AssistantScope $scope): array
    {
        $enabled = $this->modules->enabledKeys($scope->tenantId);

        return array_map(fn (array $module): string => $module[0], array_filter($this->modulesOfDocuments(), fn (array $module): bool => in_array($module[1], $enabled, true) && $scope->canSee($module[2])));
    }
}
