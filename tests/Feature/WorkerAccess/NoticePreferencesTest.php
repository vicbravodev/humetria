<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SaveNoticeTopics;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\SaveNoticeMutes;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use App\Modules\WorkerAccess\Http\Controllers\NoticePreferencesController;
use App\Modules\WorkerAccess\Support\NoticePreferences;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

mutates(NoticePreferencesController::class, NoticePreferences::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Aceros del Norte']);
    $this->ana = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'name' => 'Ana Sol', 'mobile' => '+528112344321']);
    $this->slug = asPerson($this->ana->id);
});

/** @return list<NoticeTopic> */
function mutedOf(string $employeeId): array
{
    return resolve(NoticeMutes::class)->mutedTopics($employeeId);
}

it('lives at /me/{slug}/notices, in the person\'s pages, with saving behind a recent proof', function (): void {
    expect(route('portal.notice-preferences.show', 'acme', absolute: false))->toBe('/me/acme/notices')
        ->and(Route::getRoutes()->getByName('portal.notice-preferences.show')?->gatherMiddleware())->toContain('throttle:portal-views')
        ->and(Route::getRoutes()->getByName('portal.notice-preferences.update')?->gatherMiddleware())->toContain('throttle:portal-actions', 'worker.proof');
});

it('sends a visitor to enter, and opens nothing of another company with this session', function (): void {
    session()->flush();
    $this->get(route('portal.notice-preferences.show', $this->slug))->assertRedirect(route('worker.home', $this->slug));
    $this->put(route('portal.notice-preferences.update', $this->slug), ['muted' => ['leave']])->assertRedirect(route('worker.home', $this->slug));

    $other = Tenant::factory()->create();
    asPerson($this->ana->id);
    $this->get(route('portal.notice-preferences.show', $other->slug))->assertRedirect(route('worker.home', $other->slug));

    expect(mutedOf($this->ana->id))->toBe([]);
});

it('shows the portal topics with what the person muted and what they may mute, and only the end of their own mobile', function (): void {
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Expenses, true, false)], null);
    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Leave]);

    $this->get(route('portal.notice-preferences.show', $this->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('worker-access/notices')
            ->where('slug', $this->tenant->slug)
            ->where('company', 'Aceros del Norte')
            ->where('hasMobile', true)
            ->where('mobileEnding', '4321')
            ->where('topics', [
                ['topic' => 'attendance', 'label' => 'Asistencia', 'muted' => false, 'canMute' => true],
                ['topic' => 'leave', 'label' => 'Vacaciones', 'muted' => true, 'canMute' => true],
                ['topic' => 'expenses', 'label' => 'Gastos', 'muted' => false, 'canMute' => false],
                ['topic' => 'approvals', 'label' => 'Le toca aprobar', 'muted' => false, 'canMute' => false],
                ['topic' => 'documents', 'label' => 'Documentos y políticas', 'muted' => false, 'canMute' => false],
                ['topic' => 'survey_results', 'label' => 'Encuestas (resultados)', 'muted' => false, 'canMute' => true],
                ['topic' => 'wellbeing', 'label' => 'Bienestar', 'muted' => false, 'canMute' => false],
                ['topic' => 'onboarding', 'label' => 'Nuevo ingreso', 'muted' => false, 'canMute' => false],
            ])
            ->missing('mobile'));
});

it('leaves out a topic the company sends only by mail', function (): void {
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Attendance, false, true)], null);

    $this->get(route('portal.notice-preferences.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page->where('topics.0.topic', 'leave')->has('topics', 7));
});

it('offers no switches to a person without a mobile', function (): void {
    $this->ana->update(['mobile' => null]);

    $this->get(route('portal.notice-preferences.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page->where('hasMobile', false)->where('mobileEnding', null)->where('topics', []));
});

it('says nothing of another person', function (): void {
    $luis = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'name' => 'Luis Paz', 'mobile' => '+528119998877']);
    resolve(SaveNoticeMutes::class)->handle($luis->id, [NoticeTopic::Attendance]);

    $response = $this->get(route('portal.notice-preferences.show', $this->slug))
        ->assertInertia(fn (Assert $page) => $page->where('topics.0.muted', false));

    expect($response->getContent())->not->toContain('Luis Paz')->not->toContain('+528119998877')->not->toContain($luis->id);
});

it('saves what the person muted and goes back to the page', function (): void {
    $this->from(route('portal.notice-preferences.show', $this->slug))
        ->put(route('portal.notice-preferences.update', $this->slug), ['muted' => ['leave', 'survey_results']])
        ->assertRedirect(route('portal.notice-preferences.show', $this->slug))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Guardamos sus avisos.']);

    expect(mutedOf($this->ana->id))->toEqualCanonicalizing([NoticeTopic::Leave, NoticeTopic::SurveyResults]);

    $this->put(route('portal.notice-preferences.update', $this->slug), ['muted' => []])->assertRedirect();

    expect(mutedOf($this->ana->id))->toBe([]);
});

it('ignores a topic the person may not mute', function (): void {
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Expenses, true, false)], null);

    $this->put(route('portal.notice-preferences.update', $this->slug), ['muted' => ['approvals', 'survey_invitations', 'expenses', 'leave']])->assertRedirect();

    expect(mutedOf($this->ana->id))->toBe([NoticeTopic::Leave]);
});

it('takes only known topics, once each', function (array $muted): void {
    $this->put(route('portal.notice-preferences.update', $this->slug), ['muted' => $muted])->assertSessionHasErrors();

    expect(mutedOf($this->ana->id))->toBe([]);
})->with([
    'an unknown topic' => [['leave', 'lunch']],
    'a topic twice' => [['leave', 'leave']],
    'not a list' => [['a' => 'leave']],
]);

it('saves nothing without a recent proof', function (): void {
    $this->travel(6)->minutes();

    $this->from(route('portal.notice-preferences.show', $this->slug))
        ->put(route('portal.notice-preferences.update', $this->slug), ['muted' => ['leave']])
        ->assertRedirect()
        ->assertInertiaFlash('proofRequired');

    expect(mutedOf($this->ana->id))->toBe([]);
});

it('keeps a mute on a topic the company sends only by mail for now, which the page does not offer', function (): void {
    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Attendance]);
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Attendance, false, true)], null);

    $this->put(route('portal.notice-preferences.update', $this->slug), ['muted' => ['leave']])->assertRedirect();

    expect(mutedOf($this->ana->id))->toEqualCanonicalizing([NoticeTopic::Attendance, NoticeTopic::Leave]);
});

it('names what was wrong in Spanish', function (): void {
    $this->put(route('portal.notice-preferences.update', $this->slug), ['muted' => 'leave'])
        ->assertSessionHasErrors(['muted' => 'El campo temas que apagó debe ser una lista.']);
    $this->put(route('portal.notice-preferences.update', $this->slug), ['muted' => ['lunch']])
        ->assertSessionHasErrors(['muted.0' => 'El tema que apagó seleccionado no es válido.']);
});
