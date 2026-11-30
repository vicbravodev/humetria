<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\Module;
use App\Modules\Tenancy\Models\Tenant;

/**
 * Every permission the panel knows, with its label and conditions. PermissionCatalogTest ties it to the `permissions`
 * table: a migration that adds a permission without an entry here breaks CI.
 */
final class PermissionCatalog
{
    /** @var list<PermissionDefinition>|null */
    private static ?array $all = null;

    /** @return list<PermissionDefinition> */
    public static function all(): array
    {
        return self::$all ??= [
            new PermissionDefinition('view-dashboard', 'Ver el tablero', 'general', 'Abrir el tablero con el resumen de la empresa.'),
            new PermissionDefinition('view-work-centers', 'Ver centros de trabajo', 'general', 'Consultar los centros de trabajo y su situación.'),
            new PermissionDefinition('manage-organization', 'Administrar la organización', 'general', 'Crear y editar áreas, empleados, niveles y centros de trabajo.'),
            new PermissionDefinition('manage-members', 'Administrar miembros', 'general', 'Invitar personas y cambiar sus roles.', ownerOnly: true),
            new PermissionDefinition('use-assistant', 'Usar a Humi', 'general', 'Conversar con el asistente de IA.'),
            new PermissionDefinition('view-worker-access', 'Ver acceso de trabajadores', 'general', 'Consultar quién tiene acceso a su portal.'),
            new PermissionDefinition('manage-worker-access', 'Administrar acceso de trabajadores', 'general', 'Invitar y restablecer el acceso al portal de las personas trabajadoras.'),

            new PermissionDefinition('view-nom035-route', 'Ver la ruta NOM-035', 'nom035', 'Consultar si aplica, la ruta y el expediente de NOM-035.', requiresModule: Module::Nom035),
            new PermissionDefinition('manage-campaigns', 'Administrar campañas', 'nom035', 'Crear, lanzar y cerrar evaluaciones NOM-035.', requiresModule: Module::Nom035),
            new PermissionDefinition('view-trauma-screenings', 'Ver tamizajes de la Guía I', 'nom035', 'Ver la lista identificada de personas a canalizar.', sensitive: true, requiresModule: Module::Nom035),
            new PermissionDefinition('view-interventions', 'Ver intervenciones', 'nom035', 'Consultar el programa de intervención.', requiresModule: Module::Nom035),
            new PermissionDefinition('manage-interventions', 'Administrar intervenciones', 'nom035', 'Crear acciones, registrar avance y evidencia.', requiresModule: Module::Nom035),
            new PermissionDefinition('view-disclosure', 'Ver difusión', 'nom035', 'Consultar documentos, políticas y acuses.', requiresModule: Module::Nom035),
            new PermissionDefinition('manage-disclosure', 'Administrar difusión', 'nom035', 'Publicar documentos, políticas y resultados.', requiresModule: Module::Nom035),

            new PermissionDefinition('view-telework', 'Ver NOM-037', 'nom037', 'Consultar teletrabajadores y su lista de verificación.', requiresModule: Module::Nom037),
            new PermissionDefinition('manage-telework', 'Administrar NOM-037', 'nom037', 'Gestionar teletrabajadores, documentos y comité.', requiresModule: Module::Nom037),
            new PermissionDefinition('review-workplaces', 'Revisar espacios de trabajo', 'nom037', 'Revisar los espacios de trabajo de las personas teletrabajadoras.', sensitive: true, requiresModule: Module::Nom037),

            new PermissionDefinition('view-seating', 'Ver Ley Silla', 'seating', 'Consultar asientos, evaluaciones y medidas.', requiresModule: Module::Seating),
            new PermissionDefinition('manage-seating', 'Administrar Ley Silla', 'seating', 'Gestionar asientos, medidas y encuestas.', requiresModule: Module::Seating),
            new PermissionDefinition('assess-seating', 'Evaluar riesgo de Ley Silla', 'seating', 'Registrar la evaluación de riesgo de los puestos.', requiresModule: Module::Seating),

            new PermissionDefinition('manage-complaint-channel', 'Administrar el canal de quejas', 'complaints', 'Configurar el canal y designar a quien atiende.', sensitive: true, requiresModule: Module::Complaints),
            new PermissionDefinition('handle-complaints', 'Atender quejas', 'complaints', 'Ver y dar seguimiento a las quejas asignadas.', sensitive: true, requiresModule: Module::Complaints),

            new PermissionDefinition('view-attendance', 'Ver asistencia', 'attendance', 'Consultar marcas, horarios y correcciones.', requiresModule: Module::Attendance),
            new PermissionDefinition('manage-attendance', 'Administrar asistencia', 'attendance', 'Gestionar checadores, zonas, horarios y correcciones.', requiresModule: Module::Attendance),

            new PermissionDefinition('view-vacations', 'Ver vacaciones', 'vacations', 'Consultar saldos y solicitudes.', requiresModule: Module::Vacations),
            new PermissionDefinition('manage-vacations', 'Administrar vacaciones', 'vacations', 'Gestionar políticas, saldos y solicitudes.', requiresModule: Module::Vacations),

            new PermissionDefinition('view-expenses', 'Ver gastos', 'expenses', 'Consultar anticipos, reembolsos y comprobaciones.', requiresModule: Module::Expenses),
            new PermissionDefinition('manage-expenses', 'Administrar gastos', 'expenses', 'Configurar niveles, topes y plazos, y exportar.', requiresModule: Module::Expenses),
            new PermissionDefinition('approve-expenses-accounting', 'Aprobar como contabilidad', 'expenses', 'Liberar anticipos, revisar comprobaciones y marcar pagado.', requiresModule: Module::Expenses),

            new PermissionDefinition('view-org-chart', 'Ver organigrama', 'org_chart', 'Consultar el organigrama.', requiresModule: Module::OrgChart),
            new PermissionDefinition('manage-org-chart', 'Administrar organigrama', 'org_chart', 'Editar las líneas de reporte.', requiresModule: Module::OrgChart),

            new PermissionDefinition('view-pulse', 'Ver pulso', 'pulse', 'Consultar las encuestas de pulso y sus resultados.', requiresModule: Module::Pulse),
            new PermissionDefinition('manage-pulse', 'Administrar pulso', 'pulse', 'Crear y lanzar encuestas de pulso.', requiresModule: Module::Pulse),

            new PermissionDefinition('view-climate', 'Ver clima', 'climate', 'Consultar las encuestas de clima y sus resultados.', requiresModule: Module::Climate),
            new PermissionDefinition('manage-climate', 'Administrar clima', 'climate', 'Crear y lanzar encuestas de clima.', requiresModule: Module::Climate),

            new PermissionDefinition('view-surveys', 'Ver encuestas', 'custom_surveys', 'Consultar las encuestas propias y las compartidas, con sus resultados.', requiresModule: Module::CustomSurveys),
            new PermissionDefinition('manage-surveys', 'Administrar encuestas', 'custom_surveys', 'Crear, editar, lanzar y compartir las encuestas propias y las compartidas.', requiresModule: Module::CustomSurveys),
            new PermissionDefinition('view-all-surveys', 'Ver todas las encuestas', 'custom_surveys', 'Ver todas las encuestas de la empresa, identificadas incluidas.', sensitive: true, requiresModule: Module::CustomSurveys),

            new PermissionDefinition('view-compensation', 'Ver compensación', 'compensation', 'Consultar prestaciones, salarios y escenarios.', sensitive: true, requiresModule: Module::Compensation, unionAllowed: true),
            new PermissionDefinition('manage-compensation', 'Administrar compensación', 'compensation', 'Editar prestaciones, salarios y escenarios.', sensitive: true, requiresModule: Module::Compensation, unionAllowed: true),

            new PermissionDefinition('view-recruitment', 'Ver reclutamiento', 'recruitment', 'Consultar vacantes y las métricas de reclutamiento.', requiresModule: Module::Recruitment),
            new PermissionDefinition('manage-vacancies', 'Administrar vacantes', 'recruitment', 'Crear y publicar vacantes, requisiciones y ofertas.', requiresModule: Module::Recruitment),
            new PermissionDefinition('review-candidates', 'Revisar candidatos', 'recruitment', 'Ver el CV y la ficha de cada candidato y moverlo en el proceso.', sensitive: true, requiresModule: Module::Recruitment),
            new PermissionDefinition('approve-requisitions', 'Aprobar requisiciones', 'recruitment', 'Aprobar o rechazar las requisiciones de personal.', requiresModule: Module::Recruitment),
            new PermissionDefinition('approve-offers', 'Aprobar ofertas', 'recruitment', 'Aprobar las ofertas antes de enviarlas al candidato.', requiresModule: Module::Recruitment),
            new PermissionDefinition('manage-recruitment-settings', 'Configurar reclutamiento', 'recruitment', 'Editar el aviso de privacidad, la retención, las plantillas y los catálogos.', requiresModule: Module::Recruitment),
            new PermissionDefinition('manage-candidate-privacy', 'Atender la privacidad de candidatos', 'recruitment', 'Responder solicitudes ARCO, bloquear candidatos y exportar sus datos.', sensitive: true, requiresModule: Module::Recruitment),

            new PermissionDefinition('view-onboarding', 'Ver ingresos', 'onboarding', 'Consultar el avance del expediente de cada persona nueva.', requiresModule: Module::Onboarding),
            new PermissionDefinition('review-onboarding-documents', 'Revisar documentos de ingreso', 'onboarding', 'Abrir, aceptar o rechazar los documentos que entrega cada persona nueva.', sensitive: true, requiresModule: Module::Onboarding),
            new PermissionDefinition('manage-onboarding-settings', 'Configurar ingresos', 'onboarding', 'Editar el catálogo de documentos que se piden al ingresar.', requiresModule: Module::Onboarding),
        ];
    }

    public static function find(string $name): ?PermissionDefinition
    {
        foreach (self::all() as $permission) {
            if ($permission->name === $name) {
                return $permission;
            }
        }

        return null;
    }

    /**
     * What the owner can switch on for a role of this account: not the owner's own, and for a union only compensation.
     *
     * @return list<PermissionDefinition>
     */
    public static function assignable(Tenant $tenant): array
    {
        return array_values(array_filter(
            self::all(),
            fn (PermissionDefinition $permission): bool => ! $permission->ownerOnly && $tenant->type->admits([$permission->name]),
        ));
    }

    /** Why the company cannot use the permission (its plan lacks the module), or null when it can. */
    public static function unavailableReason(Tenant $tenant, PermissionDefinition $permission): ?string
    {
        $module = $permission->requiresModule;

        return $module === null || self::available($tenant->id, $permission) ? null : 'Tu plan no incluye '.$module->label().'.';
    }

    /** Whether the company has the tool the permission belongs to (a permission of no tool is always available). */
    public static function available(string $tenantId, PermissionDefinition $permission): bool
    {
        return $permission->requiresModule === null || resolve(CompanyModules::class)->enabled($tenantId, $permission->requiresModule->value);
    }
}
