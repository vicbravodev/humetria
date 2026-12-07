<?php

declare(strict_types=1);

use App\Http\Analytics;
use App\Http\IndexablePages;
use App\Http\PageSeo;
use App\Http\SsrPages;
use App\Http\ToolPages;
use App\Modules\Demos\Enums\Tool;
use App\Modules\Demos\Models\DemoRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ToolPages::class);

/** @return array<string, array{string, string}> key => [key, slug] */
function toolPageCases(): array
{
    $cases = [];

    foreach (ToolPages::SLUGS as $key => $slug) {
        $cases[$key] = [$key, $slug];
    }

    return $cases;
}

/** @return array<string, mixed> */
function toolJsonLd(string $key): array
{
    return json_decode(PageSeo::tool($key)['jsonLd'], true, flags: JSON_THROW_ON_ERROR);
}

/**
 * @param  array<string, mixed>  $graph
 * @return array<string, mixed>
 */
function nodeOfType(array $graph, string $type): array
{
    $nodes = array_values(array_filter($graph['@graph'], fn (array $node): bool => $node['@type'] === $type));
    expect($nodes)->toHaveCount(1);

    return $nodes[0];
}

it('has a page for each tool the demo form offers, and nothing else', function (): void {
    $keys = array_keys(ToolPages::SLUGS);
    $tools = array_map(fn (Tool $tool): string => $tool->value, Tool::cases());
    sort($keys);
    sort($tools);

    expect($keys)->toBe($tools);
});

it('sells the tools added in December 2026 at their own address, in their family', function (string $key, string $slug, string $family): void {
    expect(Tool::tryFrom($key))->not->toBeNull()
        ->and(ToolPages::SLUGS[$key] ?? null)->toBe($slug)
        ->and(ToolPages::page($key)['family'])->toBe($family);
})->with([
    'recruitment' => ['recruitment', 'reclutamiento-y-seleccion', 'Talento'],
    'onboarding' => ['onboarding', 'ingreso-de-personal', 'Talento'],
    'expenses' => ['expenses', 'gastos-y-viaticos', 'Personas y sueldos'],
    'surveys' => ['surveys', 'encuestas', 'Escucha a tu gente'],
]);

it('names Registro de jornada in the family the landing lists it in', function (): void {
    expect(ToolPages::page('attendance')['family'])->toBe('Personas y sueldos');
});

it('links Reclutamiento and Ingreso de personal to each other: a hire from outside opens its file', function (): void {
    expect(array_column(ToolPages::page('recruitment')['related'], 'key'))->toContain('onboarding')
        ->and(array_column(ToolPages::page('onboarding')['related'], 'key'))->toContain('recruitment');
});

it('shows the structured interview of Reclutamiento with a real scorecard of the demo', function (): void {
    $interview = collect(ToolPages::page('recruitment')['features'])->firstWhere('kicker', 'Entrevista estructurada');

    expect($interview)->toMatchArray([
        'shot' => 'recruitment-05-scorecard',
        'alt' => 'La calificación de una entrevista con su kit',
        'caption' => 'La calificación de una entrevista con su kit',
    ]);
});

it('says Gastos y viáticos moves no money and that the SAT informs without blocking', function (): void {
    $faqs = array_column(ToolPages::page('expenses')['faqs'], 'answer');

    expect(ToolPages::page('expenses')['proof'])->toContain('Humetría no mueve dinero')
        ->and(implode(' ', $faqs))->toContain('nunca impide comprobar ni aprobar');
});

it('never calls Encuestas anonymous without naming the identified mode, and leaves the climate to Clima y pulso', function (): void {
    $page = ToolPages::page('surveys');
    $text = mb_strtolower(json_encode($page, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    expect($text)->toContain('anónima')->toContain('identificada')
        ->and(mb_strtolower($page['title'].' '.$page['h1']))->not->toContain('clima');
});

it('shows each tool at its own address, with its seo and its content', function (string $key, string $slug): void {
    config(['app.url' => 'https://humetria.example']);

    $this->get("/{$slug}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('tool')
            ->where('seo', PageSeo::tool($key))
            ->where('seo.canonical', "https://humetria.example/{$slug}")
            ->where('tool.key', $key)
            ->where('tool.h1', ToolPages::page($key)['h1'])
            ->where('tool.faqs', ToolPages::page($key)['faqs'])
            ->etc());

    expect(route(ToolPages::route($key), [], false))->toBe("/{$slug}");
})->with(toolPageCases());

it('gives each page a title of at most 60 characters and a description of at most 155, none repeated', function (): void {
    $titles = [];
    $descriptions = [];

    foreach (array_keys(ToolPages::SLUGS) as $key) {
        $seo = PageSeo::tool($key);
        expect(mb_strlen($seo['title']))->toBeLessThanOrEqual(60)
            ->and(mb_strlen($seo['description']))->toBeLessThanOrEqual(155)->toBeGreaterThan(70);
        $titles[] = $seo['title'];
        $descriptions[] = $seo['description'];
    }

    $titles[] = PageSeo::for('home')['title'];
    $titles[] = PageSeo::guide()['title'];

    expect(array_unique($titles))->toHaveCount(count($titles))
        ->and(array_unique($descriptions))->toHaveCount(count($descriptions));
});

it('describes each tool with three steps, three to five blocks, a before and after and four to six questions, and promises nothing it cannot', function (string $key): void {
    $page = ToolPages::page($key);
    $text = mb_strtolower(json_encode($page, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    expect($page['steps'])->toHaveCount(3)
        ->and(count($page['features']))->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(5)
        ->and(count($page['beforeAfter']))->toBeGreaterThanOrEqual(3)
        ->and(count($page['audience']))->toBe(3)
        ->and(count($page['faqs']))->toBeGreaterThanOrEqual(4)->toBeLessThanOrEqual(6)
        ->and($text)->not->toContain('garantiza')->not->toContain('el mejor')->not->toContain('la mejor')
        ->not->toContain('100 %')->not->toContain('100%');
})->with(array_keys(ToolPages::SLUGS));

it('promises privacy only as far as the system keeps it', function (string $key): void {
    $text = mb_strtolower(json_encode(ToolPages::page($key), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

    expect($text)->not->toContain('de nadie')->not->toContain('nadie puede saber')->not->toContain('anónima de verdad')
        ->not->toContain('sin ip');

    if (str_contains($text, 'huella')) {
        expect($text)->toContain('nunca la recibe');
    }
})->with(array_keys(ToolPages::SLUGS));

it('shows real screenshots of the product, in light and dark, that exist in public/images/tools', function (string $key): void {
    $page = ToolPages::page($key);
    $shots = [...array_column($page['features'], 'shot'), ...array_column($page['steps'], 'shot')];

    foreach ($shots as $shot) {
        if (str_ends_with($shot, '-mobile')) {
            expect(public_path("images/tools/{$shot}.webp"))->toBeFile();
        } else {
            expect(public_path("images/tools/{$shot}-light.webp"))->toBeFile()
                ->and(public_path("images/tools/{$shot}-dark.webp"))->toBeFile();
        }
    }

    foreach ($page['steps'] as $step) {
        expect(trim($step['alt']))->not->toBe('');
    }

    foreach ($page['features'] as $feature) {
        expect(trim($feature['alt']))->not->toBe('')->and(trim($feature['caption']))->not->toBe('');
    }
})->with(array_keys(ToolPages::SLUGS));

it('shows the steps on three different screens, and the person on the phone in one of them', function (string $key): void {
    $shots = array_column(ToolPages::page($key)['steps'], 'shot');

    expect(array_unique($shots))->toHaveCount(3);

    if (! in_array($key, ['ley_silla', 'org_chart', 'compensation'], true)) {
        expect(array_filter($shots, fn (string $shot): bool => str_ends_with($shot, '-mobile')))->toHaveCount(1);
    }
})->with(array_keys(ToolPages::SLUGS));

it('links each page to three other tools, with the reason', function (string $key): void {
    $related = ToolPages::page($key)['related'];
    $keys = array_column($related, 'key');

    expect($keys)->toHaveCount(3)
        ->and(array_unique($keys))->toHaveCount(3)
        ->and($keys)->not->toContain($key);

    foreach ($related as $item) {
        expect(ToolPages::SLUGS)->toHaveKey($item['key'])
            ->and(trim($item['why']))->not->toBe('');
    }
})->with(array_keys(ToolPages::SLUGS));

it('gives every choice of the interactive piece its answer', function (string $key): void {
    $pick = ToolPages::page($key)['pick'];

    if ($pick === null) {
        expect(true)->toBeTrue();

        return;
    }

    expect(count($pick['options']))->toBeGreaterThanOrEqual(2);

    foreach ($pick['options'] as $option) {
        expect(trim($option['label']))->not->toBe('')->and(trim($option['answer']))->not->toBe('')->and(trim($option['detail']))->not->toBe('');
    }
})->with(array_keys(ToolPages::SLUGS));

it('cites a source for every rule it says the law sets', function (string $key): void {
    foreach (ToolPages::page($key)['norm']['rules'] ?? [] as $rule) {
        expect(trim($rule['source']))->not->toBe('');
    }
})->with(array_keys(ToolPages::SLUGS));

it('tells search engines what each page is: the software, its questions, its film and where it sits', function (string $key, string $slug): void {
    config(['app.url' => 'https://humetria.example', 'app.films_url' => 'https://files.example.com/films/1']);
    $page = ToolPages::page($key);
    $graph = toolJsonLd($key);

    $app = nodeOfType($graph, 'SoftwareApplication');
    $faq = nodeOfType($graph, 'FAQPage');
    $video = nodeOfType($graph, 'VideoObject');
    $crumbs = nodeOfType($graph, 'BreadcrumbList');

    expect($app)->toMatchArray(['name' => "Humetría · {$page['name']}", 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'url' => "https://humetria.example/{$slug}"])
        ->and($app)->not->toHaveKey('aggregateRating')->not->toHaveKey('review')
        ->and(array_column($faq['mainEntity'], 'name'))->toBe(array_column($page['faqs'], 'question'))
        ->and($faq['mainEntity'][0]['acceptedAnswer']['text'])->toBe($page['faqs'][0]['answer'])
        ->and($video['contentUrl'])->toBe("https://files.example.com/films/1/{$page['film']['name']}.mp4")
        ->and($video['thumbnailUrl'])->toBe("https://files.example.com/films/1/{$page['film']['name']}.jpg")
        ->and($video['duration'])->toBe('PT'.$page['film']['duration'].'S')
        ->and($video['uploadDate'])->toBe($page['film']['uploaded'])
        ->and(array_column($crumbs['itemListElement'], 'name'))->toBe(['Inicio', $page['name']])
        ->and($crumbs['itemListElement'][1]['item'])->toBe("https://humetria.example/{$slug}");
})->with(toolPageCases());

it('names the film the landing plays, with its duration', function (string $key): void {
    $film = ToolPages::page($key)['film'];
    $tools = (string) file_get_contents(resource_path('js/components/landing/landing-tools.ts'));

    expect(preg_match("/name: '{$film['name']}',\\s*timing: \\{[^}]*duration: ([0-9.]+)/", $tools, $match))->toBe(1)
        ->and($film['duration'])->toBe((int) round((float) $match[1]));
})->with(array_keys(ToolPages::SLUGS));

it('jumps to each chapter where the recorded voice starts it, with its title', function (string $key): void {
    $film = ToolPages::page($key)['film'];
    $id = substr($film['name'], strlen('humetria-'));
    $recorded = json_decode((string) file_get_contents(base_path("video/voice/chapters.{$id}.json")), true, flags: JSON_THROW_ON_ERROR);
    $tools = (string) file_get_contents(resource_path('js/components/landing/landing-tools.ts'));

    expect(preg_match("/name: '{$film['name']}',\\s*timing: \\{ starts: \\[([^\\]]*)\\], duration: ([0-9.]+) \\},\\s*chapters: \\[([^\\]]*)\\]/", $tools, $match))->toBe(1)
        ->and(array_map(floatval(...), explode(',', $match[1])))->toBe(array_map(floatval(...), array_column($recorded['chapters'], 'at')))
        ->and((float) $match[2])->toBe((float) $recorded['durationSec'])
        ->and(array_map(fn (string $label): string => trim($label, " \n'"), explode(',', trim($match[3], " \n,"))))->toBe(array_column($recorded['chapters'], 'label'));
})->with(['nom_035', 'nom_037', 'ley_silla', 'complaints', 'compensation', 'attendance', 'leave', 'org_chart', 'engagement', 'recruitment', 'onboarding', 'expenses', 'surveys']);

it('shows the guide on the workday of 2027 at its address, linked from the attendance page', function (): void {
    config(['app.url' => 'https://humetria.example']);

    $this->get('/guias/registro-de-jornada-2027')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('guide')
            ->where('seo', PageSeo::guide())
            ->where('seo.canonical', 'https://humetria.example/guias/registro-de-jornada-2027')
            ->where('guide.h1', ToolPages::guide()['h1'])
            ->etc());

    $guide = ToolPages::guide();
    $graph = json_decode(PageSeo::guide()['jsonLd'], true, flags: JSON_THROW_ON_ERROR);

    expect(mb_strlen(PageSeo::guide()['title']))->toBeLessThanOrEqual(60)
        ->and(mb_strlen(PageSeo::guide()['description']))->toBeLessThanOrEqual(155)
        ->and(count($guide['sections']))->toBeGreaterThanOrEqual(3)
        ->and(nodeOfType($graph, 'Article')['headline'])->toBe($guide['h1'])
        ->and(array_column(nodeOfType($graph, 'BreadcrumbList')['itemListElement'], 'name'))->toBe(['Inicio', 'Registro de jornada', 'Guía 2027']);

    foreach ($guide['sections'] as $section) {
        expect($section['sources'])->not->toBeEmpty();
    }
});

it('serves every tool page and the guide to anyone, with GET only and without a session', function (): void {
    foreach ([...ToolPages::routes(), ToolPages::GUIDE_ROUTE] as $name) {
        $route = Route::getRoutes()->getByName($name);

        expect($route)->not->toBeNull()
            ->and($route?->methods())->toContain('GET')
            ->and($route?->gatherMiddleware())->not->toContain('auth');
    }
});

it('lets search engines index them and renders them in Node', function (): void {
    foreach (array_keys(ToolPages::SLUGS) as $key) {
        expect(IndexablePages::includes(ToolPages::route($key)))->toBeTrue()
            ->and(SsrPages::ALLOWED[ToolPages::route($key)] ?? null)->toBe('tool');
    }

    expect(IndexablePages::includes(ToolPages::GUIDE_ROUTE))->toBeTrue()
        ->and(SsrPages::ALLOWED[ToolPages::GUIDE_ROUTE] ?? null)->toBe('guide');
});

it('measures the tool pages and the guide as it measures the landing', function (string $uri): void {
    config(['services.posthog.project_token' => 'phc_'.str_repeat('a', 40), 'services.posthog.consent_default' => 'granted']);
    $request = Request::create($uri);
    $request->setRouteResolver(fn () => Route::getRoutes()->match($request));

    expect(Analytics::projectToken($request))->not->toBeNull()
        ->and(Analytics::errorToken($request))->toBeNull();
})->with(['/registro-de-jornada', '/nom-035', '/guias/registro-de-jornada-2027']);

it('remembers where a visitor of a tool page came from, an ad click included, for the demo they ask for', function (): void {
    config(['services.posthog.consent_default' => 'granted']);

    $this->get('/registro-de-jornada?utm_source=google&utm_medium=cpc&utm_campaign=checador')->assertOk();

    expect(session('demo_attribution'))->toMatchArray(['source' => 'google', 'campaign' => 'checador']);
});

it('sends whoever asked for a demo from a tool page back to that page, and anything else to the landing', function (?string $page, string $back): void {
    $this->post(route('demo-requests.store'), [
        'name' => 'Ana Prueba', 'email' => 'ana@empresa.mx', 'whatsapp' => '55 1234 5678', 'company' => 'Empresa Ejemplo',
        'profile' => 'company', 'workforce' => '51_100', 'tools' => ['attendance'], 'form_extra' => '',
        ...($page === null ? [] : ['page' => $page]),
    ])->assertRedirect(route($back).'#agenda-una-demo');

    expect(DemoRequest::query()->count())->toBe(1);
})->with([
    'a tool page' => ['tools.attendance', 'tools.attendance'],
    'the guide' => ['guides.workday-2027', 'guides.workday-2027'],
    'the landing' => ['home', 'home'],
    'no page' => [null, 'home'],
    'a page that is not public' => ['dashboard', 'home'],
    'nonsense' => ['../../admin', 'home'],
]);

it('answers 404 to a tool that does not exist', function (): void {
    $this->get('/registro-de-asistencia')->assertNotFound();
});

it('answers the questions of the law with the sources docs/normas gives them', function (string $key, string $question, string $quote): void {
    $answer = collect(ToolPages::page($key)['faqs'])->firstWhere('question', $question)['answer'] ?? '';

    expect($answer)->toContain($quote);
})->with([
    // docs/normas/ley-silla/criterios.md, C-15.
    'ley silla fine' => ['ley_silla', '¿Cuál es la multa?', 'van de 50 a 5,000 UMA por persona afectada, y se duplican si reinciden'],
    // The computer is the LFT's, art. 330-E; the chair, supplies and accessories, the norm's 5.7.
    'nom-037 equipment' => ['nom_037', '¿Qué equipo debe dar la empresa?', 'numeral 5.7 y LFT, art. 330-E'],
    // Guía I for every center comes from 5.5; the thresholds of II and III, from 2 and 7.1.
    'nom-035 guides' => ['nom_035', '¿Qué guías de la NOM-035 le tocan a mi empresa?', 'numerales 2, 5.5 y 7.1'],
]);

it('says the electronic workday record starts in 2027 for whom the STPS sets, which it has not published yet', function (): void {
    $attendance = ToolPages::page('attendance');
    $answer = fn (string $question): string => collect($attendance['faqs'])->firstWhere('question', $question)['answer'] ?? '';
    $guide = json_encode(ToolPages::guide(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    // docs/normas/jornada: the date is the law's; to whom it applies, and whether gradually, the STPS decides (transitorio quinto).
    expect($attendance['chip'])->not->toContain('Obligatorio')
        ->and($answer('¿Desde cuándo es obligatorio el registro electrónico de jornada?'))->toContain('La STPS definirá a qué empresas aplica y si será gradual')
        ->and($answer('¿Cuánto es la multa por no registrar la jornada?'))->toContain('a quien la STPS determine como obligado')
        ->and($guide)->not->toContain('es obligatorio desde el 1 de enero de 2027')
        ->toContain('si será gradual')->toContain('a quien la STPS determine como obligado');
});

it('does not promise server time for marks made without connection', function (): void {
    $text = json_encode(ToolPages::page('attendance'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    expect($text)->not->toContain('El reloj del teléfono no cuenta')->not->toContain('nadie adelanta')
        ->toContain('por verificar');
});

it('says which candidate data periods the company sets, and that the thirty day block is fixed', function (): void {
    $recruitment = ToolPages::page('recruitment');
    $answer = collect($recruitment['faqs'])->firstWhere('question', '¿Cuánto tiempo guardo los datos de un candidato?')['answer'];

    // docs/normas/reclutamiento C-07: the retention period is the company's; the block lasts 30 days and it cannot change it.
    expect($recruitment['pick']['lead'])->not->toContain('Los plazos son de tu empresa')->toContain('El bloqueo dura 30 días fijos')
        ->and($answer)->toContain('30 días fijos de bloqueo')->not->toContain('Por omisión, 6 meses después de su proceso y 30 días bloqueado');
});

it('ties the anonymity of a custom survey to the minimum of the company', function (): void {
    $text = json_encode(ToolPages::page('surveys'), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

    // CLAUDE.md, privacy: with a minimum of 1 no text promises to hide anyone.
    expect($text)->not->toContain('Nadie sabe qué contestó cada quien')->not->toContain('puede saber qué contestó una persona')
        ->toContain('La respuesta no se liga a la persona');
});

it('says an import opens a file only for a recent hire', function (): void {
    $answer = collect(ToolPages::page('onboarding')['faqs'])->firstWhere('question', '¿Se abre un expediente para quien ya trabajaba en la empresa?')['answer'];

    // Onboarding\Listeners\OpenOnHire::RECENT_DAYS.
    expect($answer)->toContain('últimos 30 días')->not->toContain('No al importar tu plantilla.');
});
