<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\Application;
use Illuminate\Foundation\Http\FormRequest;

/** «Contratar» is managing vacancies, as making the offer is. An application of another company is a 404. */
final class HireRequest extends FormRequest
{
    private ?Application $application = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-vacancies') !== true) {
            return false;
        }

        $application = $this->route('application');
        $this->application = (is_string($application) ? Application::query()->whereKey($application)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function application(): Application
    {
        return $this->application ?? abort(404);
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
