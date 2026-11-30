<?php

declare(strict_types=1);

use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Models\Participant;
use App\Modules\Campaigns\Models\ParticipantInstrument;
use App\Modules\Responses\Models\TraumaScreening;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

$looks = [
    'light desktop' => [false, false],
    'dark desktop' => [true, false],
    'light mobile' => [false, true],
    'dark mobile' => [true, true],
];

/**
 * A person invited to Guía I and the guide given, whose link is /survey/the-token.
 *
 * @param  list<string>  $instruments
 */
function invitedPerson(array $instruments = ['nom035.guide-i', 'nom035.guide-iii']): Participant
{
    $tenant = Tenant::factory()->create(['trade_name' => 'Autopartes del Bajío']);
    $campaign = Campaign::factory()->active(now()->addDays(10)->toDateString())->create([
        'tenant_id' => $tenant->id,
        'instruments' => $instruments,
    ]);
    $participant = Participant::factory()->create(['campaign_id' => $campaign->id, 'token_hash' => Participant::hashToken('the-token')]);

    foreach ($instruments as $instrument) {
        ParticipantInstrument::factory()->create(['participant_id' => $participant->id, 'instrument' => $instrument]);
    }

    return $participant;
}

it('opens the survey with what the norm asks to say before it', function (bool $dark, bool $mobile): void {
    invitedPerson();

    visitPage('campaigns/survey', '/survey/the-token', $dark, $mobile)
        ->assertSee('Autopartes del Bajío')
        ->assertSee('Confidencial')
        ->assertSee('dos últimos meses')
        ->assertSee('No hay respuestas correctas ni incorrectas.')
        // In the middle of a survey the seal is the image alone: nobody is taken out of it.
        ->assertScript('() => document.querySelectorAll("footer img[src*=humetria-sello]").length > 0 && document.querySelector("footer a") === null', true);
})->with($looks);

// With reduced motion the survey opens still (auditoria-motion.md, prueba 7).
it('opens the survey still with reduced motion', function (): void {
    invitedPerson();

    visit('/survey/the-token', ['reducedMotion' => 'reduce'])->on()->mobile()
        ->assertSee('Confidencial')
        ->assertScript(movingWithReducedMotion(), '[]')
        ->assertNoJavaScriptErrors();
});

// C-17 says what the welcome must say; it is ordered, not cut: what it is, the confidentiality, «Antes de empezar», how long and until when, the guides.
it('orders the welcome with how long it takes and «Comenzar» stuck to the bottom of the phone', function (bool $dark): void {
    invitedPerson();

    $page = visitPage('campaigns/survey', '/survey/the-token', $dark, true)
        ->assertSee('Evaluación NOM-035 · 2 guías')
        ->assertSee('Antes de empezar')
        ->assertSee('Piense en los dos últimos meses.')
        ->assertSee('Conteste todas las preguntas.')
        ->assertSee('Unos 20 min en total')
        ->assertSee('Hasta el')
        ->assertSee('Acontecimientos traumáticos severos · 5 min')
        ->assertSee('Factores de riesgo psicosocial y entorno organizacional · 15 min');

    // Before any scroll, «Comenzar» already sits at the foot of the screen, over the guides.
    $page->assertScript('() => { const button = [...document.querySelectorAll("button")].find((it) => it.textContent.trim() === "Comenzar"); const box = button.getBoundingClientRect(); return box.bottom <= window.innerHeight && box.bottom > window.innerHeight - 100; }', true)
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true);
})->with(['light' => false, 'dark' => true]);

// Option B of the review: section I of Guía I is one sentence of the norm with its list, so it is asked whole, word for word (C-21).
it('asks Guía I section I on one screen: the sentence of the norm and its six events, each with Sí and No', function (bool $dark): void {
    invitedPerson(['nom035.guide-i']);

    $page = visitPage('campaigns/survey', '/survey/the-token', $dark, true, fn ($page) => $page->click('Comenzar')->click('Empezar'))
        ->assertSee('¿Ha presenciado o sufrido alguna vez, durante o con motivo del trabajo un acontecimiento como los siguientes:')
        ->assertSee('Accidente que tenga como consecuencia la muerte, la pérdida de un miembro o una lesión grave?')
        ->assertSee('Amenazas?, o')
        ->assertSee('Cualquier otro que ponga en riesgo su vida o salud, y/o la de otras personas?')
        ->assertScript('() => document.querySelectorAll("main fieldset").length', 6)
        // Sí and No side by side under each event, like the paper form; no «Pregunta n de 6» over each one.
        ->assertScript('() => [...document.querySelectorAll("main fieldset")].every((set) => { const [yes, no] = set.querySelectorAll("label"); return Math.abs(yes.getBoundingClientRect().top - no.getBoundingClientRect().top) < 1; })', true)
        ->assertDontSee('Pregunta 1 de 6')
        ->assertScript('() => [...document.querySelectorAll("main fieldset label")].every((option) => option.getBoundingClientRect().height >= 44)', true)
        ->assertButtonDisabled('Enviar respuestas');

    // The six events are long: «Anterior» and the main button stay at the foot of the screen while the person reads.
    $page->assertScript('() => { const button = [...document.querySelectorAll("button")].find((it) => it.textContent.includes("Enviar respuestas")); const box = button.getBoundingClientRect(); return box.bottom <= window.innerHeight && box.bottom > window.innerHeight - 100; }', true);

    $page->script(ANSWER_SCREEN);
    $page->assertButtonEnabled('Enviar respuestas');
})->with(['light' => false, 'dark' => true]);

// Between guides: the guide just sent is confirmed, with what is left and the choice to go on or come back later.
it('confirms a guide just sent with what is left, and goes on to the next one or back to the list', function (bool $dark): void {
    invitedPerson(['nom035.guide-i', 'nom035.guide-iii']);

    $page = visitPage('campaigns/survey', '/survey/the-token', $dark, true, function ($page): void {
        $page->click('Comenzar')->click('Empezar');
        answerGuide($page);
    })
        ->assertSee('Guía I enviada')
        ->assertSee('Gracias. Le falta la Guía III, de unos 15 minutos. Puede seguir ahora o volver después con este mismo enlace.')
        ->assertScript('() => document.querySelector("main [data-slot=arc-meter]").getAttribute("aria-label")', '1 de 2 guías enviadas')
        ->assertSee('Seguir después');

    $page->click('Seguir después')
        ->assertSee('Enviada')
        ->assertSee('Continuar con la Guía III')
        ->click('Continuar con la Guía III')
        ->assertSee('anónima');
})->with(['light' => false, 'dark' => true]);

it('opens the list, not the confirmation, when the person comes back with the link after sending a guide', function (): void {
    invitedPerson(['nom035.guide-i', 'nom035.guide-iii']);
    ParticipantInstrument::query()->withoutGlobalScopes()->where('instrument', 'nom035.guide-i')->update(['status' => 'completed', 'completed_at' => now()]);

    visit('/survey/the-token')->on()->mobile()
        ->assertSee('Continuar con la Guía III')
        ->assertDontSee('Guía I enviada');
});

it('explains a link that does not work, naming no company', function (bool $dark, bool $mobile): void {
    invitedPerson();

    visitPage('campaigns/survey', '/survey/not-the-token', $dark, $mobile)
        ->assertSee('Este enlace ya no está disponible')
        ->assertDontSee('Autopartes del Bajío');
})->with($looks);

/**
 * Answers every question on the screen as a person would, by clicking: "Algunas veces" on each item (or "No" in Guía
 * I), "No" to serving clients and "Sí" to supervising people. Then presses the main button and says which it was.
 */
const ANSWER_SCREEN = <<<'JS'
    () => {
        const gate = { serves_clients: 'no', supervises: 'yes' };
        document.querySelectorAll('fieldset').forEach((fieldset) => {
            const first = fieldset.querySelector('input[type=radio]');
            if (first === null) return;
            const value = gate[first.name] ?? (fieldset.querySelector('input[value=sometimes]') ? 'sometimes' : 'no');
            fieldset.querySelector(`input[value="${value}"]`).click();
        });
        return true;
    }
JS;

const PRESS_MAIN = <<<'JS'
    () => {
        const button = [...document.querySelectorAll('button')].find((candidate) => /Siguiente|Enviar respuestas/.test(candidate.textContent));
        const label = button?.textContent.trim() ?? 'none';
        button?.click();
        return label;
    }
JS;

/** Answers screen after screen until the guide is sent. */
function answerGuide(Pest\Browser\Api\AwaitableWebpage $page): void
{
    foreach (range(1, 90) as $screen) {
        $page->script(ANSWER_SCREEN);

        if ($page->script(PRESS_MAIN) === 'Enviar respuestas') {
            return;
        }
    }

    throw new RuntimeException('The guide never ended.');
}

it('lets the employee answer Guía I and Guía II from the phone, one question per screen', function (): void {
    $participant = invitedPerson(['nom035.guide-i', 'nom035.guide-ii']);

    $page = visit('/survey/the-token')->on()->mobile()
        ->click('Comenzar')
        ->assertSee('sí lleva su nombre')
        ->click('Empezar')
        ->assertSee('Sección 1 de 4')
        ->assertSee('Amenazas?, o');

    answerGuide($page);

    $page->assertSee('Guía I enviada')
        ->click('Continuar con la Guía II')
        ->assertSee('anónima')
        ->click('Empezar')
        ->assertSee('Para responder las preguntas siguientes considere las condiciones de su centro de trabajo');

    answerGuide($page);

    $page->assertSee('Gracias, terminó')
        ->assertSee('Ya contestó todo lo que le correspondía')
        ->assertNoJavaScriptErrors();

    $response = App\Modules\Responses\Models\AnonymousResponse::query()->withoutGlobalScopes()->sole();
    $screening = TraumaScreening::query()->withoutGlobalScopes()->sole();

    expect($screening->employee_id)->toBe($participant->employee_id)
        ->and($screening->requires_clinical_assessment)->toBeFalse()
        ->and($screening->answers)->toHaveCount(6)
        ->and($response->answers['serves_clients'])->toBe('no')
        ->and($response->answers['supervises'])->toBe('yes')
        ->and($response->answers)->not->toHaveKey('41')
        ->and($response->answers)->toHaveKey('46')
        ->and($response->answers)->toHaveCount(45);
});

it('asks up to three questions of a section per screen on a computer, and never moves on by itself', function (): void {
    invitedPerson(['nom035.guide-iii']);

    $page = visit('/survey/the-token')
        ->click('Comenzar')
        ->click('Empezar')
        ->assertSee('Su avance')
        ->assertSee('Pregunta 1 de 5')
        ->assertSee('Pregunta 3 de 5')
        ->assertDontSee('Pregunta 4 de 5')
        ->assertButtonDisabled('Siguiente');

    $page->script(ANSWER_SCREEN);

    $page->assertSee('Pregunta 1 de 5')
        ->assertButtonEnabled('Siguiente')
        ->click('Siguiente')
        ->assertSee('Pregunta 4 de 5');
});

// Decision of the owner (decisiones.md, «Acabado fino y movimiento»): the screen slides in from the side only after the press.
it('slides the next screen in from the side after «Siguiente», and back from the other side; never on arriving', function (): void {
    invitedPerson(['nom035.guide-iii']);

    $page = visit('/survey/the-token')
        ->click('Comenzar')
        ->click('Empezar')
        ->assertSee('Pregunta 1 de 5')
        ->assertScript("() => document.querySelector('[data-step-enter]') === null", true);

    $page->script(ANSWER_SCREEN);

    $page->assertScript("() => document.querySelector('[data-step-enter]') === null", true)
        ->click('Siguiente')
        ->assertSee('Pregunta 4 de 5')
        ->assertScript("() => document.querySelector('[data-step-enter]').dataset.stepEnter", 'forward')
        ->assertScript("() => getComputedStyle(document.querySelector('[data-step-enter]')).animationName", 'step-from-right')
        ->click('Anterior')
        ->assertSee('Pregunta 1 de 5')
        ->assertScript("() => getComputedStyle(document.querySelector('[data-step-enter]')).animationName", 'step-from-left');
});

it('changes the screen without sliding with reduced motion', function (): void {
    invitedPerson(['nom035.guide-iii']);

    $page = visit('/survey/the-token', ['reducedMotion' => 'reduce'])->click('Comenzar')->click('Empezar');
    $page->script(ANSWER_SCREEN);

    $page->click('Siguiente')
        ->assertSee('Pregunta 4 de 5')
        ->assertScript("() => getComputedStyle(document.querySelector('[data-step-enter]')).animationName", 'none');
});

// The design system's 44 px rule holds in the survey on a computer too: «Empezar», «Siguiente» and «Enviar respuestas» never shrink to 40.
it('keeps the buttons that move the survey on at 44 px or more on a computer', function (): void {
    invitedPerson(['nom035.guide-iii']);
    $height = fn (string $label): string => "() => Math.round([...document.querySelectorAll('button')].find((button) => button.textContent.trim() === '{$label}').getBoundingClientRect().height) >= 44";

    $page = visit('/survey/the-token')
        ->click('Comenzar')
        ->assertSee('Empezar')
        ->assertScript($height('Empezar'), true)
        ->click('Empezar')
        ->assertSee('Pregunta 1 de 5')
        ->assertScript($height('Siguiente'), true);
});

it('keeps what was answered on the device after a reload, and picks up at the first unanswered question', function (): void {
    invitedPerson(['nom035.guide-iii']);

    $page = visit('/survey/the-token')->click('Comenzar')->click('Empezar');
    $page->script(ANSWER_SCREEN);
    $page->click('Siguiente')->assertSee('Pregunta 4 de 5');

    reloadPage($page)
        ->click('Comenzar')
        ->click('Empezar')
        ->assertSee('Sección 1 de 14')
        ->assertSee('3 de 5 respondidas')
        ->assertSee('Pregunta 4 de 5')
        ->assertDontSee('Pregunta 1 de 5')
        ->assertButtonDisabled('Siguiente')
        // What was answered is still there, one screen back.
        ->click('Anterior')
        ->assertSee('Pregunta 1 de 5')
        ->assertButtonEnabled('Siguiente');
});

it('picks up at the first unanswered question on a phone too', function (): void {
    invitedPerson(['nom035.guide-iii']);

    $page = visit('/survey/the-token')->on()->mobile()->click('Comenzar')->click('Empezar');

    foreach (range(1, 2) as $screen) {
        $page->script(ANSWER_SCREEN);
        $page->click('Siguiente');
    }

    reloadPage($page->assertSee('Pregunta 3 de 5'))
        ->click('Comenzar')
        ->click('Empezar')
        ->assertSee('Pregunta 3 de 5')
        ->assertSee('2 de 5 respondidas')
        ->assertButtonDisabled('Siguiente');
});

it('stays on the same question when the screen narrows to a phone', function (): void {
    invitedPerson(['nom035.guide-iii']);

    $page = visit('/survey/the-token')->click('Comenzar')->click('Empezar');
    $page->script(ANSWER_SCREEN);
    $page->click('Siguiente')->assertSee('Pregunta 4 de 5');

    $page->resize(375, 812)
        ->assertSee('Pregunta 4 de 5')
        ->assertDontSee('Pregunta 2 de 5');
});

it('moves the focus to each new screen, so a screen reader announces it', function (bool $mobile): void {
    invitedPerson(['nom035.guide-ii']);

    $page = visitPage('campaigns/survey', '/survey/the-token', mobile: $mobile, reach: fn ($page) => $page->click('Comenzar')->click('Empezar'))
        ->assertScript('() => document.activeElement.textContent.includes("Para responder las preguntas siguientes")');

    $page->script(ANSWER_SCREEN);
    $page->click('Siguiente')
        ->assertScript('() => document.activeElement.getAttribute("tabindex") === "-1" && document.activeElement.closest("main") !== null');
})->with(['desktop' => false, 'mobile' => true]);

it('goes back from the first question of a guide to its introduction', function (): void {
    invitedPerson(['nom035.guide-iii']);

    visit('/survey/the-token')->on()->mobile()
        ->click('Comenzar')
        ->click('Empezar')
        ->assertSee('Pregunta 1 de 5')
        ->assertButtonEnabled('Anterior')
        ->click('Anterior')
        ->assertSee('Empezar')
        ->assertDontSee('Pregunta 1 de 5');
});

it('keeps a long company name inside the header on a phone', function (): void {
    invitedPerson(['nom035.guide-iii']);
    Tenant::query()->update(['trade_name' => 'Autopartes, Componentes y Refacciones Automotrices del Bajío Occidental de México']);

    visit('/survey/the-token')->on()->mobile()
        ->assertSee('Confidencial')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('() => { const header = document.querySelector("header"); const box = header.getBoundingClientRect(); return [...header.querySelectorAll("p")].every((part) => { const it = part.getBoundingClientRect(); return it.top >= box.top && it.bottom <= box.bottom && it.right <= box.right; }); }');
});

it('says there is nothing left when the used link is opened again', function (bool $dark, bool $mobile): void {
    $participant = invitedPerson(['nom035.guide-i']);
    ParticipantInstrument::query()->withoutGlobalScopes()->update(['status' => 'completed', 'completed_at' => now()]);

    visitPage('campaigns/survey', '/survey/the-token', $dark, $mobile)
        ->assertSee('Gracias, terminó')
        ->assertSee('Ya contestó todo lo que le correspondía')
        ->assertSee('Autopartes del Bajío')
        // Once it ended, the seal takes to the landing, apart and with no referrer.
        ->assertPresent('footer a[href="/?utm_source=sello&utm_medium=producto&utm_campaign=hecho-con&utm_content=encuesta-fin"][target="_blank"][rel="noopener noreferrer"]')
        // The closing shared with the pulse: the arch full with its check, in the middle of the screen.
        ->assertScript('() => document.querySelector("main [data-slot=arc-meter] path:last-of-type").getAttribute("stroke-dashoffset")', '0')
        ->assertScript('() => document.querySelector("main [data-slot=arc-meter] svg.lucide-check") !== null', true)
        ->assertScript('() => { const box = document.querySelector("main [data-slot=arc-meter]").getBoundingClientRect(); return box.top > window.innerHeight * 0.15; }', true);
})->with($looks);

it('shows each question as the design system asks: the instruction, the question and five large options', function (bool $dark, bool $mobile): void {
    invitedPerson(['nom035.guide-ii']);

    visitPage('campaigns/survey', '/survey/the-token', $dark, $mobile, fn ($page) => $page->click('Comenzar')->click('Empezar'))
        ->assertSee('Sección 1 de 8')
        ->assertSee('Mi trabajo me exige hacer mucho esfuerzo físico')
        ->assertSee('Casi siempre')
        ->assertSee('Nadie de su empresa puede ver lo que contesta.');
})->with($looks);

it('clears what the device kept for a link once it no longer works', function (): void {
    invitedPerson(['nom035.guide-i']);
    $page = visit('/survey/the-token');
    $page->script("() => { localStorage.setItem('humetria:survey:the-token:nom035.guide-i', '{\"1\":\"yes\"}'); localStorage.setItem('appearance', 'dark'); return true; }");
    ParticipantInstrument::query()->withoutGlobalScopes()->update(['status' => 'completed', 'completed_at' => now()]);

    reloadPage($page)
        ->assertSee('Ya contestó todo lo que le correspondía')
        ->assertScript("() => localStorage.getItem('humetria:survey:the-token:nom035.guide-i')", null)
        ->assertScript("() => localStorage.getItem('appearance')", 'dark');
});

it('goes back from a guide\'s introduction to the list of guides', function (): void {
    invitedPerson();

    visit('/survey/the-token')
        ->click('Comenzar')
        ->assertSee('sí lleva su nombre')
        ->click('Anterior')
        ->assertSee('No hay respuestas correctas ni incorrectas.')
        ->assertSee('Comenzar');
});

it('says the survey is confidential before the first question, in the header and at the foot', function (bool $mobile): void {
    invitedPerson(['nom035.guide-iii']);

    visitPage('campaigns/survey', '/survey/the-token', mobile: $mobile)
        ->assertSeeIn('header[class]', 'Confidencial')
        ->assertSeeIn('main[class]', 'Sus respuestas son confidenciales')
        ->click('Comenzar')
        ->click('Empezar')
        ->assertSeeIn('main[class]', 'Nadie de su empresa puede ver lo que contesta.')
        ->assertScript('() => [...document.querySelectorAll("main fieldset label")].every((option) => option.getBoundingClientRect().height >= 56)');
})->with(['desktop' => false, 'mobile' => true]);

it('takes a submission whose session expired back to the survey with the answers kept, and sends it again', function (): void {
    invitedPerson(['nom035.guide-i']);
    $page = visit('/survey/the-token')->click('Comenzar')->click('Empezar');
    $page->script(ANSWER_SCREEN);

    // The session runs out while the person answers. The app answers in this same process, whose session store still
    // holds the last request's data in memory: forgetting it leaves only what the expired handler gives back, as a new
    // PHP process would. The real CSRF check runs, as in production (it steps aside in unit tests), for a browser that
    // sends no Fetch Metadata (Safari before 16.4): only the token vouches for the request, and it died with the session.
    $this->travel((int) config('session.lifetime') + 1)->minutes();
    app('session')->driver()->flush();
    app()->bind(PreventRequestForgery::class, fn (Application $app) => new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery
    {
        public function handle($request, Closure $next)
        {
            $request->headers->remove('Sec-Fetch-Site');

            return parent::handle($request, $next);
        }

        protected function runningUnitTests()
        {
            return false;
        }
    });

    $page->click('Enviar respuestas')
        ->assertSee('La página se actualizó por seguridad. Sus respuestas siguen guardadas en este dispositivo: envíelas de nuevo.')
        ->assertPathIs('/survey/the-token')
        // Still on the last screen, every answer in place.
        ->assertSee('Amenazas?, o')
        ->assertScript('() => [...document.querySelectorAll("fieldset")].every((fieldset) => fieldset.querySelector("input[type=radio]:checked")?.value === "no")')
        ->click('Enviar respuestas')
        ->assertSee('Gracias, terminó')
        ->assertNoJavaScriptErrors();

    expect(TraumaScreening::query()->withoutGlobalScopes()->count())->toBe(1);
});

// E-04: the answers wait on the phone; sending without signal says so and sends by itself when it is back, once.
it('says there is no signal when sending, and sends by itself when it is back', function (): void {
    invitedPerson(['nom035.guide-ii']);

    $page = visit('/survey/the-token')->on()->mobile()->click('Comenzar')->click('Empezar');
    // Every request fails as without a network until `__offline` is turned off.
    $page->script('() => { const send = XMLHttpRequest.prototype.send; window.__offline = true; XMLHttpRequest.prototype.send = function (...args) { if (window.__offline) { setTimeout(() => this.onerror?.(), 0); return; } send.apply(this, args); }; }');
    answerGuide($page);

    $page->assertSee('Sin conexión:')
        ->assertSee('se enviará sola cuando vuelva la señal')
        ->assertSee('Sus respuestas siguen en este teléfono.')
        ->assertNoJavaScriptErrors();

    expect(App\Modules\Responses\Models\AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);

    $page->script('() => { window.__offline = false; window.dispatchEvent(new Event("online")); }');
    $page->assertSee('Gracias, terminó')->assertDontSee('Sin conexión:')->assertNoJavaScriptErrors();

    expect(App\Modules\Responses\Models\AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(1);
});

// E-07: the same words for everyone after a NOM-035 survey, so the screen never says who needs a clinical assessment.
it('ends a NOM-035 survey with where to go for attention, the same for everyone', function (): void {
    invitedPerson(['nom035.guide-ii']);

    $page = visit('/survey/the-token')->on()->mobile()->click('Comenzar')->click('Empezar');
    answerGuide($page);

    $page->assertSee('Gracias, terminó')
        ->assertSee('Si algo de lo que contestó le sigue afectando, puede pedir atención a Recursos Humanos o acudir a su clínica del IMSS.')
        ->assertSee('Si sus respuestas indican que la necesita, Recursos Humanos le buscará.');
});

// C-03 and C-17: Ley Silla's survey presents itself as what it is.
it('opens the Ley Silla survey with its own cover, with no NOM-035 and no two months', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['trade_name' => 'Autopartes del Bajío']);
    $campaign = Campaign::factory()->active(now()->addDays(10)->toDateString())->create(['tenant_id' => $tenant->id, 'kind' => App\Modules\Campaigns\Enums\CampaignKind::SeatingSurvey, 'instruments' => ['seating.survey']]);
    $participant = Participant::factory()->create(['campaign_id' => $campaign->id, 'token_hash' => Participant::hashToken('the-token')]);
    ParticipantInstrument::factory()->create(['participant_id' => $participant->id, 'instrument' => 'seating.survey']);

    visitPage('campaigns/survey', '/survey/the-token', $dark, $mobile)
        ->assertSee('Encuesta sobre su trabajo de pie')
        ->assertDontSee('NOM-035')
        ->assertDontSee('dos últimos meses')
        ->assertSee('No hay respuestas correctas ni incorrectas.');
})->with($looks);

// H-11 and H-14: readable with the text doubled, a heading for screen readers, and a word about shared phones.
it('stays readable with the text at 200 %, has a heading on each screen and warns about a shared device', function (): void {
    invitedPerson(['nom035.guide-iii']);

    $page = visit('/survey/the-token')->on()->mobile()->click('Comenzar');
    $page->assertSee('Sus respuestas se guardan en este equipo hasta que las envíe. Si el equipo es compartido, termine en una sola sesión.')
        ->click('Empezar');
    $page->script('() => { document.documentElement.style.fontSize = "200%"; return true; }');

    $page->assertScript('() => document.documentElement.scrollWidth <= document.documentElement.clientWidth', true)
        ->assertScript('() => document.querySelectorAll("h1").length', 1)
        // The company name wraps, it is never cut with an ellipsis.
        ->assertScript('() => [...document.querySelectorAll("header p")].every((name) => getComputedStyle(name).textOverflow !== "ellipsis" && getComputedStyle(name).whiteSpace !== "nowrap")', true)
        ->assertNoJavaScriptErrors();
});

// H-11, the cover of a guide: with the text doubled at 375 px nothing leaves the width and the company name never touches «Confidencial».
it('reflows the cover of a guide with the text at 200 %, with no button out of the width nor the header overlapped', function (): void {
    invitedPerson(['seating.survey']);
    Tenant::query()->update(['trade_name' => 'Demo NOM-035']);

    $page = visit('/survey/the-token')->on()->mobile()->click('Comenzar');
    $page->assertSee('Empezar');
    $page->script('() => { document.documentElement.style.fontSize = "200%"; return true; }');

    // The header is as wide as the layout; whatever sticks out past it is overflow (innerWidth grows with it on a phone).
    $page->assertScript('() => { const width = document.querySelector("header").getBoundingClientRect().right; return [...document.querySelectorAll("main button")].every((button) => button.getBoundingClientRect().right <= width); }', true)
        ->assertScript('() => { const [name, lock] = document.querySelectorAll("header p"); const a = name.getBoundingClientRect(); const b = lock.getBoundingClientRect(); return a.right <= b.left + 1 || a.bottom <= b.top + 1 || b.bottom <= a.top + 1; }', true)
        ->assertNoJavaScriptErrors();
});
