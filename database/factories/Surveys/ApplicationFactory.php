<?php

declare(strict_types=1);

namespace Database\Factories\Surveys;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\SurveyVersion;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A draft application by roster to the whole company, on the first version of a survey of the same company. The launched
 * states freeze the version and the minimum per group, as launching does.
 *
 * @extends Factory<Application>
 */
final class ApplicationFactory extends Factory
{
    protected $model = Application::class;

    /**
     * @return array<model-property<Application>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'version_id' => fn (array $attributes) => SurveyVersionFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'survey_id' => fn (array $attributes) => $this->version($attributes)->survey_id,
            'name' => 'Seguridad en almacén · Monterrey',
            'entry' => EntryChannel::Roster,
            'status' => ApplicationStatus::Draft,
            'opens_on' => now()->addDay()->toDateString(),
            'closes_on' => now()->addDays(14)->toDateString(),
            'field_values' => [],
            'audience' => [],
        ];
    }

    public function roster(): self
    {
        return $this->state(['entry' => EntryChannel::Roster]);
    }

    public function openLink(): self
    {
        return $this->state(function (): array {
            $token = Str::random(40);

            return ['entry' => EntryChannel::OpenLink, 'public_token_hash' => hash('sha256', $token), 'public_token_encrypted' => Crypt::encryptString($token)];
        });
    }

    public function scheduled(): self
    {
        return $this->launched(ApplicationStatus::Scheduled, now()->addDays(3)->toDateString(), now()->addDays(17)->toDateString());
    }

    public function open(): self
    {
        return $this->launched(ApplicationStatus::Open, now()->subDay()->toDateString(), now()->addDays(13)->toDateString());
    }

    public function closed(): self
    {
        return $this->launched(ApplicationStatus::Closed, now()->subDays(15)->toDateString(), now()->subDay()->toDateString());
    }

    private function launched(ApplicationStatus $status, string $opensOn, string $closesOn): self
    {
        return $this->state([
            'version_id' => fn (array $attributes) => SurveyVersionFactory::new()->frozen()->state(['tenant_id' => $attributes['tenant_id']]),
            'status' => $status,
            'opens_on' => $opensOn,
            'closes_on' => $closesOn,
            'min_group' => 5,
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $attributes
     */
    private function version(array $attributes): SurveyVersion
    {
        $id = $attributes['version_id'];

        return SurveyVersion::query()->withoutGlobalScopes()->findOrFail(is_string($id) ? $id : throw new InvalidArgumentException('A version id is needed.'));
    }
}
