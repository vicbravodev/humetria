<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Providers;

use App\Modules\Assistant\Console\EvaluateAssistant;
use App\Modules\Assistant\Console\QualityAssistant;
use App\Modules\Assistant\Contracts\AiAccess;
use App\Modules\Assistant\Contracts\HumiActivity;
use App\Modules\Assistant\Listeners\DeleteMemberConversations;
use App\Modules\Assistant\Listeners\SendLlmAnalytics;
use App\Modules\Assistant\Models\ConversationParticipant;
use App\Modules\Assistant\Support\ComplianceReaders;
use App\Modules\Assistant\Support\Readers\AccessReader;
use App\Modules\Assistant\Support\Readers\AttendanceReader;
use App\Modules\Assistant\Support\Readers\BrandReader;
use App\Modules\Assistant\Support\Readers\ClimateReader;
use App\Modules\Assistant\Support\Readers\CompensationReader;
use App\Modules\Assistant\Support\Readers\ComplaintsReader;
use App\Modules\Assistant\Support\Readers\DisclosureReader;
use App\Modules\Assistant\Support\Readers\ExpensesReader;
use App\Modules\Assistant\Support\Readers\Nom035Reader;
use App\Modules\Assistant\Support\Readers\Nom037Reader;
use App\Modules\Assistant\Support\Readers\OnboardingReader;
use App\Modules\Assistant\Support\Readers\OrgChartReader;
use App\Modules\Assistant\Support\Readers\PulseReader;
use App\Modules\Assistant\Support\Readers\RecruitmentReader;
use App\Modules\Assistant\Support\Readers\SeatingReader;
use App\Modules\Assistant\Support\Readers\SignaturesReader;
use App\Modules\Assistant\Support\Readers\SignupReader;
use App\Modules\Assistant\Support\Readers\SurveysReader;
use App\Modules\Assistant\Support\Readers\VacationsReader;
use App\Modules\Assistant\Support\Readers\WhatsAppReader;
use App\Modules\Assistant\Support\TenantAiAccess;
use App\Modules\Assistant\Support\TenantHumiActivity;
use App\Modules\Assistant\Support\ToolRegistry;
use App\Modules\Assistant\Tools\GetCampaignProgress;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Assistant\Tools\GetFirstSteps;
use App\Modules\Assistant\Tools\GetMyPending;
use App\Modules\Assistant\Tools\GetRecruitmentStatus;
use App\Modules\Assistant\Tools\GetRiskResults;
use App\Modules\Assistant\Tools\ListPendingActions;
use App\Modules\Assistant\Tools\OfferChoices;
use App\Modules\Assistant\Tools\SearchRegulations;
use App\Modules\Tenancy\Events\MemberRemoved;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Events\AgentStreamed;
use Laravel\Ai\Events\PromptingAgent;
use Laravel\Ai\Events\StreamingAgent;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;

/**
 * Humi, the AI assistant. Its routes live in routes/assistant.php, required from the company group in routes/company.php.
 */
final class AssistantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AiAccess::class, TenantAiAccess::class);
        $this->app->bind(HumiActivity::class, TenantHumiActivity::class);

        // One reader per norm, in the order Humi tells them: a new norm (Ley Silla, violencia laboral…) is one more here.
        $this->app->singleton(ComplianceReaders::class, fn (Application $app): ComplianceReaders => new ComplianceReaders([
            $app->make(Nom035Reader::class),
            $app->make(DisclosureReader::class),
            $app->make(Nom037Reader::class),
            $app->make(SeatingReader::class),
            $app->make(VacationsReader::class),
            $app->make(ComplaintsReader::class),
            $app->make(PulseReader::class),
            $app->make(ClimateReader::class),
            // Encuestas is in no plan: told only to a company granted it, and counted over what the person may see.
            $app->make(SurveysReader::class),
            $app->make(AttendanceReader::class),
            $app->make(OrgChartReader::class),
            // Compensación is a module of Integral (or hired alone): told only to a company that has it.
            $app->make(CompensationReader::class),
            // Gastos too: what waits for accounting, counted.
            $app->make(ExpensesReader::class),
            // Reclutamiento is in every plan but the union's: told only to a company that has it.
            $app->make(RecruitmentReader::class),
            // Ingreso goes with Reclutamiento: told only to a company that has it.
            $app->make(OnboardingReader::class),
            // Solicitudes de alta are of Empleados, which every company has: told only while a link takes requests or one waits.
            $app->make(SignupReader::class),
            // Nor are the actas: each module's line is told only to a company that has it and to whoever sees its area.
            $app->make(SignaturesReader::class),
            // Roles y permisos are not a module: every company has them.
            $app->make(AccessReader::class),
            // Nor is the brand: every company has one, and only its owner changes it.
            $app->make(BrandReader::class),
            // Nor is WhatsApp: its owner turns it on, accepts its words and picks its topics.
            $app->make(WhatsAppReader::class),
        ], [Nom035Reader::class => 'nom035', DisclosureReader::class => 'nom035', Nom037Reader::class => 'nom037', SeatingReader::class => 'seating', VacationsReader::class => 'vacations', ComplaintsReader::class => 'complaints', PulseReader::class => 'pulse', ClimateReader::class => 'climate', SurveysReader::class => 'custom_surveys', AttendanceReader::class => 'attendance', OrgChartReader::class => 'org_chart', CompensationReader::class => 'compensation', ExpensesReader::class => 'expenses', RecruitmentReader::class => 'recruitment', OnboardingReader::class => 'onboarding'], [
            // What each area asks to be seen in the panel (RoutePermissions). Quejas and Compensación keep their figures
            // from whoever may not see them themselves; Roles y permisos tells each person their own.
            BrandReader::class => 'manage-members', WhatsAppReader::class => 'manage-members', SignupReader::class => 'manage-organization',
            Nom035Reader::class => 'view-nom035-route', DisclosureReader::class => 'view-disclosure', Nom037Reader::class => 'view-telework', SeatingReader::class => 'view-seating', VacationsReader::class => 'view-vacations', PulseReader::class => 'view-pulse', ClimateReader::class => 'view-climate', SurveysReader::class => 'view-surveys', AttendanceReader::class => 'view-attendance', OrgChartReader::class => 'view-org-chart', ExpensesReader::class => 'view-expenses', RecruitmentReader::class => 'view-recruitment', OnboardingReader::class => 'view-onboarding',
        ]));

        // The tools of Humi: a new module adds its own here.
        $this->app->singleton(ToolRegistry::class, fn (Application $app): ToolRegistry => new ToolRegistry($app, [
            GetComplianceOverview::class,
            GetCampaignProgress::class,
            GetRiskResults::class,
            ListPendingActions::class,
            SearchRegulations::class,
            GetFirstSteps::class,
            OfferChoices::class,
            GetRecruitmentStatus::class,
            GetMyPending::class,
        ], [
            // Regulations are not a module of the company: Humi always has them. A tool that reads two norms stays with either.
            GetComplianceOverview::class => ['nom035', 'nom037', 'seating', 'vacations', 'complaints', 'pulse', 'climate', 'custom_surveys', 'attendance', 'org_chart', 'compensation', 'expenses', 'recruitment', 'onboarding'],
            GetCampaignProgress::class => ['nom035'],
            GetRiskResults::class => ['nom035'],
            ListPendingActions::class => ['nom035', 'nom037'],
            GetRecruitmentStatus::class => ['recruitment', 'onboarding'],
            // What waits for the person: offered while the company has any tool of Pendientes (PendingInbox::TOOLS).
            GetMyPending::class => ['vacations', 'expenses', 'attendance', 'onboarding', 'recruitment', 'complaints', 'nom037', 'nom035'],
        ]));
    }

    public function boot(): void
    {
        // The SDK stores the participant's class in each conversation: an alias, so renaming the class keeps the history.
        Relation::morphMap(['assistant_participant' => ConversationParticipant::class]);

        Event::listen(MemberRemoved::class, DeleteMemberConversations::class);

        // One instance per process: it remembers when each call to a model started, to tell PostHog how long it took.
        $this->app->singleton(SendLlmAnalytics::class);
        Event::listen([PromptingAgent::class, StreamingAgent::class], [SendLlmAnalytics::class, 'started']);
        // Both by name: Laravel matches a listener to an event's interfaces, not to its parent class.
        Event::listen([AgentPrompted::class, AgentStreamed::class], [SendLlmAnalytics::class, 'answered']);
        Event::listen(AgentFailed::class, [SendLlmAnalytics::class, 'failed']);
        Event::listen(ToolInvoked::class, [SendLlmAnalytics::class, 'toolInvoked']);
        Event::listen(ToolFailed::class, [SendLlmAnalytics::class, 'toolFailed']);

        if ($this->app->runningInConsole()) {
            $this->commands([EvaluateAssistant::class, QualityAssistant::class]);
        }
    }
}
