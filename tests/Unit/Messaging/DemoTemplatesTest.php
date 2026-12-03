<?php

declare(strict_types=1);

use App\Modules\Messaging\Enums\TemplateButtonType;
use App\Modules\Messaging\Enums\TemplateCategory;
use App\Modules\Messaging\Support\TemplateButton;
use App\Modules\Messaging\Support\TemplateDefinition;
use App\Modules\Messaging\Support\TemplateRegistry;
use Tests\TestCase;

uses(TestCase::class);

mutates(TemplateRegistry::class);

/** The three templates of the demo conversations, as submitted to Meta on 2026-12-02 (§7 of the design). */
it('registers the templates of the demo conversations word for word, with their footer, category and quick replies', function (string $key, string $body, TemplateCategory $category, array $buttons, array $variables): void {
    $template = (new TemplateRegistry)->get($key);

    expect($template)->toBeInstanceOf(TemplateDefinition::class)
        ->and($template->header)->toBeNull()
        ->and($template->body)->toBe($body)
        ->and($template->footer)->toBe('Humetría')
        ->and($template->language)->toBe('es_MX')
        ->and($template->category)->toBe($category)
        ->and($template->topic)->toBeNull()
        ->and($template->bodyVariables())->toBe($variables)
        ->and(array_map(fn (TemplateButton $button): string => $button->text, $template->buttons))->toBe($buttons)
        ->and(array_map(fn (TemplateButton $button): TemplateButtonType => $button->type, $template->buttons))->each->toBe(TemplateButtonType::QuickReply);
})->with([
    'demo_followup_v1' => ['demo_followup_v1', 'Hola {{nombre}}, recibimos tu solicitud de demo de Humetría para {{empresa}}. ¿Cuándo te gustaría agendarla? Elige una opción o escríbenos aquí.', TemplateCategory::Utility, ['Elegir horario', 'Prefiero una llamada', 'Dejar de recibir'], ['nombre', 'empresa']],
    'demo_resume_v1' => ['demo_resume_v1', 'Hola {{nombre}}, queremos retomar tu solicitud de demo de Humetría para {{empresa}}. ¿Todavía te interesa agendarla?', TemplateCategory::Marketing, ['Elegir horario', 'Dejar de recibir'], ['nombre', 'empresa']],
    // Submitted as UTILITY; Meta took it as MARKETING (checked 2026-12-03).
    'team_new_message_v1' => ['team_new_message_v1', 'Tienes un mensaje nuevo de {{empresa}} en la consola de Humetría. Entra para contestarlo.', TemplateCategory::Marketing, [], ['empresa']],
]);

it('gives the name of the person who asked for a demo its example', function (): void {
    expect((new TemplateRegistry)->get('demo_followup_v1')->examples)->toBe(['empresa' => 'Industrias Ejemplo', 'nombre' => 'Laura'])
        ->and((new TemplateRegistry)->get('team_new_message_v1')->examples)->toBe(['empresa' => 'Industrias Ejemplo']);
});

it('registers them and enables them, now that Meta approved them', function (string $key): void {
    $registry = new TemplateRegistry;

    expect($registry->all())->toHaveKey($key)
        ->and($registry->enabled($key))->toBeTrue();
})->with(['demo_followup_v1', 'demo_resume_v1', 'team_new_message_v1']);
