<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Enums\StageType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A pipeline and its stages in order. SavePipelineTemplate checks where postulación and contratación go. */
final class PipelineTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-recruitment-settings') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'stages' => ['required', 'array', 'min:2', 'max:15'],
            'stages.*.name' => ['required', 'string', 'max:120'],
            'stages.*.type' => ['required', Rule::enum(StageType::class)],
            'stages.*.notify_candidate' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['stages.*.name.required' => 'Escribe el nombre de la etapa.', 'stages.*.type.required' => 'Elige el tipo de la etapa.'];
    }

    public function name(): string
    {
        return $this->string('name')->toString();
    }

    /** @return list<array{name: string, type: StageType, notifyCandidate: bool}> */
    public function stages(): array
    {
        $stages = [];

        foreach (array_keys($this->array('stages')) as $index) {
            $stages[] = [
                'name' => $this->string("stages.{$index}.name")->toString(),
                'type' => StageType::from($this->string("stages.{$index}.type")->toString()),
                'notifyCandidate' => $this->boolean("stages.{$index}.notify_candidate"),
            ];
        }

        return $stages;
    }
}
