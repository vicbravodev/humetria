<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Impersonation;
use App\Models\User;
use App\Modules\Campaigns\Contracts\OpenCampaigns;
use App\Modules\Conversations\Contracts\ConversationBadges;
use App\Modules\Demos\Contracts\DemoGuide;
use App\Modules\FirstSteps\Contracts\FirstSteps;
use App\Modules\Tenancy\Contracts\CompanyBranding;
use App\Modules\Tenancy\Contracts\DemoCompanies;
use App\Modules\Tenancy\Data\CompanyBrand;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\Middleware;
use Inertia\Support\Header;
use stdClass;

final class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /** The shared prop, and its deferred group, of the unread conversations. */
    public const string CONVERSATIONS = 'conversations';

    /** Whether the console tells the person in the browser when that count goes up: only its poll asks for it, beside the count. */
    public const string CONVERSATION_NOTICES = 'conversationNotices';

    /** Its group while WhatsApp is off: the entry is not promised before the count says some conversation is there to read. */
    public const string CONVERSATIONS_HISTORY = 'conversations-history';

    /**
     * Every page under /admin (the panel and its login) and under /me (the person's portal: their week, marks and hours) is
     * kept encrypted in the browser's history: once the person signs out, leaves or says «No soy» (or opens modo tableta)
     * the key is forgotten, and «Atrás» asks the server again instead of showing their pages to whoever uses the device next. Set on every request: the factory outlives one request in a long-lived process.
     *
     * @param  Closure(Request): mixed  $next
     */
    public function handle(Request $request, Closure $next): mixed
    {
        Inertia::encryptHistory($request->is('admin', 'admin/*', 'me/*'));

        return parent::handle($request, fn (Request $request): mixed => $this->answersUnreadConversations($request)
            ? Inertia::render($request->header(Header::PARTIAL_COMPONENT, ''))->toResponse($request)
            : $next($request));
    }

    /**
     * The load of the menu's count of unread conversations, which comes after each page of whoever attends them (share()): it is
     * answered from the shared props alone, without opening the page again, so what a page records when seen happens once.
     */
    private function answersUnreadConversations(Request $request): bool
    {
        return $request->isMethod('GET')
            && $request->inertia()
            && $this->asksOnlyConversations($request)
            && is_string($request->header(Header::PARTIAL_COMPONENT))
            // It runs before the route's middleware: it asks the verified email the console's routes ask.
            && $request->user()?->hasVerifiedEmail() === true
            && $this->attendsConversations($request);
    }

    /** @return array<string, mixed> the menu's count, after the page, and whether to tell it in the browser, only when asked */
    private function conversations(?User $user): array
    {
        return [
            self::CONVERSATIONS => $this->unreadConversations(),
            self::CONVERSATION_NOTICES => Inertia::optional(fn (): array => ['browser' => $user !== null && app(ConversationBadges::class)->browserNotices($user->id)]),
        ];
    }

    /** The count, alone or with the browser's notices (the console's poll): never anything of the page itself. */
    private function asksOnlyConversations(Request $request): bool
    {
        $only = explode(',', (string) $request->header(Header::PARTIAL_ONLY, ''));

        return in_array(self::CONVERSATIONS, $only, true) && array_diff($only, [self::CONVERSATIONS, self::CONVERSATION_NOTICES]) === [];
    }

    private function unreadConversations(): DeferProp
    {
        $badges = app(ConversationBadges::class);
        $offered = $badges->offered();

        return Inertia::defer(
            fn (): ?array => $offered || $badges->held() ? ['unread' => $badges->unreadTotal()] : null,
            $offered ? self::CONVERSATIONS : self::CONVERSATIONS_HISTORY,
        );
    }

    private function attendsConversations(Request $request): bool
    {
        return $request->user()?->can('attend-conversations') ?? false;
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Where to write to Humetria; null while none is configured, so no notice carries an empty mail link.
            'support' => ['email' => $this->supportEmail()],
            // The profiles configured for the landing footer: only https links, in a fixed order.
            'social' => $this->socialLinks(),
            // Where the landing's films and their posters live (R2's public bucket in production).
            'filmsUrl' => Config::string('app.films_url'),
            'auth' => [
                'user' => $request->user(),
                'isSuperadmin' => $request->user()?->isSuperadmin() ?? false,
                'isStaff' => $request->user()?->isStaff() ?? false,
            ],
            // The superadmin working as auth.user, for the banner that lets them out; null otherwise.
            'impersonator' => $this->impersonatorName(),
            // Seconds before that entry ends by itself, for the banner's countdown; only while someone is impersonating, so a
            // page without a session (and its SSR golden file) does not change.
            ...$this->impersonationLeft(),
            // The company routes override these (Tenancy's ResolveTenant); the kernel only gives the defaults.
            'tenant' => null,
            'tenants' => [],
            // The NOM-035 count and the next deadline in the sidebar. Read when the page renders, after ResolveTenant
            // has shared the company: outside one, nothing is asked.
            // Only whoever sees NOM-035's route is told its evaluations, not even their counts: the Comisión and the handlers
            // of complaints never are (NOM-037, criterio C-25), nor a role of the company's own without that permission.
            'inCourse' => fn (): ?array => $this->seesNom035() ? $this->inCourse() : null,
            // The guided tour of the company's owner: nobody else is asked anything, and outside a company nothing is.
            'firstSteps' => fn (): ?array => $this->firstSteps($request),
            // Every page of the demo company, its reports above all, carries the «DEMO» mark (DemoMark). Read when the page
            // renders: the company routes and the report links set the company before then.
            'demo' => fn (): bool => app(DemoCompanies::class)->isCurrent(),
            // The guide of a demo session, to the superadmin presenting it in the demo company; null for everyone else.
            'demoGuide' => fn (): ?array => $this->demoGuide($request),
            // White label: the logo, the name and the accent of the company the page works in (null outside one). Humetría stays
            // only as the "hecho con humetría" seal.
            'brand' => fn (): ?CompanyBrand => app(CompanyBranding::class)->current(),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // How many conversations of WhatsApp wait unread, for the console's menu: only to whoever attends them, after the page.
            // While WhatsApp is off, the entry stays only for conversations already held: null, and no entry, without them.
            ...($this->attendsConversations($request) ? $this->conversations($request->user()) : []),
        ];
    }

    /**
     * @return list<array{network: string, url: string}>
     */
    private function socialLinks(): array
    {
        $links = [];

        foreach (['linkedin', 'facebook', 'instagram'] as $network) {
            $url = config("app.social.{$network}");

            if (is_string($url) && str_starts_with($url, 'https://')) {
                $links[] = ['network' => $network, 'url' => $url];
            }
        }

        return $links;
    }

    /**
     * What every page shares, read from nothing that can be down (no database, no session, no user): the error page
     * falls back to it when share() is what failed.
     *
     * @return array<string, mixed>
     */
    public function safeShare(Request $request): array
    {
        return [
            'errors' => new stdClass,
            'name' => config('app.name'),
            'support' => ['email' => $this->supportEmail()],
            'social' => $this->socialLinks(),
            'filmsUrl' => Config::string('app.films_url'),
            'auth' => ['user' => null, 'isSuperadmin' => false, 'isStaff' => false],
            'impersonator' => null,
            'tenant' => null,
            'tenants' => [],
            'inCourse' => null,
            'firstSteps' => null,
            'demo' => false,
            'demoGuide' => null,
            'brand' => null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    private function supportEmail(): ?string
    {
        $email = config('app.support_email');

        return is_string($email) && $email !== '' ? $email : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function firstSteps(Request $request): ?array
    {
        $tenant = Inertia::getShared('tenant');
        $user = $request->user();

        if ($user === null || ! is_array($tenant) || ($tenant['role'] ?? null) !== 'owner') {
            return null;
        }

        return app(FirstSteps::class)->forUser($user->id, impersonated: app(Impersonation::class)->isActive())?->toArray();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function demoGuide(Request $request): ?array
    {
        // Outside the demo nothing is asked: a real company's pages run no query for it.
        if (! app(DemoCompanies::class)->isCurrent()) {
            return null;
        }

        $guide = app(DemoGuide::class);
        $route = $request->route()?->getName();

        // Only a page opened in full is a visit: neither a partial reload (the guide's own, or any other) nor a page fetched
        // ahead while a link is hovered (Inertia's prefetch).
        $prefetch = $request->header('Purpose') === 'prefetch';

        if (is_string($route) && ! $request->hasHeader('X-Inertia-Partial-Component') && ! $prefetch) {
            $guide->recordVisit($route);
        }

        return $guide->forCurrentRequest(advance: ! $prefetch);
    }

    private function seesNom035(): bool
    {
        $tenant = Inertia::getShared('tenant');

        return is_array($tenant) && is_array($tenant['permissions'] ?? null) && ($tenant['permissions']['view_nom035_route'] ?? false) === true;
    }

    /**
     * @return array{count: int, daysLeft: int|null, elapsed: int}
     */
    private function inCourse(): array
    {
        $inCourse = app(OpenCampaigns::class)->inCourse();

        return ['count' => $inCourse->count, 'daysLeft' => $inCourse->daysLeft, 'elapsed' => $inCourse->elapsed];
    }

    /**
     * @return array{impersonationLeft?: int}
     */
    private function impersonationLeft(): array
    {
        $left = app(Impersonation::class)->secondsLeft();

        return $left === null ? [] : ['impersonationLeft' => $left];
    }

    private function impersonatorName(): ?string
    {
        $id = app(Impersonation::class)->impersonatorId();

        return $id === null ? null : User::query()->find($id)?->name;
    }
}
