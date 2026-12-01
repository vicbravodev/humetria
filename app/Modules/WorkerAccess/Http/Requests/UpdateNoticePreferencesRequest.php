<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Requests;

use App\Modules\Tenancy\Data\NoticeTopic;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * «Mis avisos»: the topics the person turns off on WhatsApp, each once (none turns them all back on). One they may not mute is
 * taken and ignored by SaveNoticeMutes.
 */
final class UpdateNoticePreferencesRequest extends FormRequest
{
    /** The session of the person is the credential (RequireWorkerSession): the controller asks it who they are. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'muted' => ['present', 'array', 'list'],
            'muted.*' => ['required', 'distinct', Rule::enum(NoticeTopic::class)],
        ];
    }

    /** @return list<NoticeTopic> */
    public function muted(): array
    {
        return array_values(array_filter(array_map(
            fn (int $index): ?NoticeTopic => $this->enum("muted.{$index}", NoticeTopic::class),
            array_keys($this->array('muted')),
        )));
    }
}
