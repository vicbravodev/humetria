<?php

declare(strict_types=1);

use App\Modules\Announcements\Providers\AnnouncementsServiceProvider;
use App\Modules\Assistant\Providers\AssistantServiceProvider;
use App\Modules\Attendance\Providers\AttendanceServiceProvider;
use App\Modules\Billing\Providers\BillingServiceProvider;
use App\Modules\Blog\Providers\BlogServiceProvider;
use App\Modules\Campaigns\Providers\CampaignsServiceProvider;
use App\Modules\Compensation\Providers\CompensationServiceProvider;
use App\Modules\Complaints\Providers\ComplaintsServiceProvider;
use App\Modules\Conversations\Providers\ConversationsServiceProvider;
use App\Modules\Demos\Providers\DemosServiceProvider;
use App\Modules\Disclosure\Providers\DisclosureServiceProvider;
use App\Modules\Engagement\Providers\EngagementServiceProvider;
use App\Modules\Expenses\Providers\ExpensesServiceProvider;
use App\Modules\FirstSteps\Providers\FirstStepsServiceProvider;
use App\Modules\Instruments\Providers\InstrumentsServiceProvider;
use App\Modules\Interventions\Providers\InterventionsServiceProvider;
use App\Modules\Leave\Providers\LeaveServiceProvider;
use App\Modules\Messaging\Providers\MailTrackingServiceProvider;
use App\Modules\Messaging\Providers\MessagingServiceProvider;
use App\Modules\Notifications\Providers\NotificationsServiceProvider;
use App\Modules\Onboarding\Providers\OnboardingServiceProvider;
use App\Modules\Operations\Providers\OperationsServiceProvider;
use App\Modules\Organization\Providers\OrganizationServiceProvider;
use App\Modules\Recruitment\Providers\RecruitmentServiceProvider;
use App\Modules\Responses\Providers\ResponsesServiceProvider;
use App\Modules\Results\Providers\ResultsServiceProvider;
use App\Modules\Seating\Providers\SeatingServiceProvider;
use App\Modules\Signatures\Providers\SignaturesServiceProvider;
use App\Modules\Sso\Providers\SsoServiceProvider;
use App\Modules\Surveys\Providers\SurveysServiceProvider;
use App\Modules\Telework\Providers\TeleworkServiceProvider;
use App\Modules\Tenancy\Providers\TenancyServiceProvider;
use App\Modules\WorkerAccess\Providers\WorkerAccessServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
    DemosServiceProvider::class,
    TenancyServiceProvider::class,
    BillingServiceProvider::class,
    OrganizationServiceProvider::class,
    InstrumentsServiceProvider::class,
    CampaignsServiceProvider::class,
    ResponsesServiceProvider::class,
    ResultsServiceProvider::class,
    InterventionsServiceProvider::class,
    TeleworkServiceProvider::class,
    SeatingServiceProvider::class,
    WorkerAccessServiceProvider::class,
    AttendanceServiceProvider::class,
    NotificationsServiceProvider::class,
    LeaveServiceProvider::class,
    CompensationServiceProvider::class,
    ExpensesServiceProvider::class,
    RecruitmentServiceProvider::class,
    OnboardingServiceProvider::class,
    ComplaintsServiceProvider::class,
    DisclosureServiceProvider::class,
    SignaturesServiceProvider::class,
    EngagementServiceProvider::class,
    SurveysServiceProvider::class,
    AssistantServiceProvider::class,
    FirstStepsServiceProvider::class,
    SsoServiceProvider::class,
    MessagingServiceProvider::class,
    MailTrackingServiceProvider::class,
    ConversationsServiceProvider::class,
    OperationsServiceProvider::class,
    AnnouncementsServiceProvider::class,
    BlogServiceProvider::class,
];
