<?php

declare(strict_types=1);

namespace Database\Factories\Surveys;

use App\Modules\Surveys\Models\AnonymousComment;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open text to a question of an open anonymous application.
 *
 * @extends Factory<AnonymousComment>
 */
final class AnonymousCommentFactory extends Factory
{
    protected $model = AnonymousComment::class;

    /**
     * @return array<model-property<AnonymousComment>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'application_id' => fn (array $attributes) => ApplicationFactory::new()->open()->state(['tenant_id' => $attributes['tenant_id']]),
            'question_key' => 'q_comments',
            'body' => 'El curso fue claro y práctico.',
        ];
    }
}
