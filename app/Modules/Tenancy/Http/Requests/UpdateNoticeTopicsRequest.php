<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** «Avisos» in Canales: every topic once, whether it goes by WhatsApp and whether the person may mute it. The owner's. */
final class UpdateNoticeTopicsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-members');
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'topics' => ['required', 'array', 'list', 'size:'.count(NoticeTopic::cases())],
            'topics.*' => ['required', 'array:topic,whatsapp_enabled,person_can_mute'],
            'topics.*.topic' => ['required', 'distinct', Rule::enum(NoticeTopic::class)],
            'topics.*.whatsapp_enabled' => ['required', 'boolean'],
            'topics.*.person_can_mute' => ['required', 'boolean'],
        ];
    }

    /** @return list<NoticeTopicSetting> */
    public function toData(): array
    {
        $settings = [];

        foreach (array_keys($this->array('topics')) as $index) {
            $topic = $this->enum("topics.{$index}.topic", NoticeTopic::class);

            if ($topic !== null) {
                $settings[] = new NoticeTopicSetting($topic, $this->boolean("topics.{$index}.whatsapp_enabled"), $this->boolean("topics.{$index}.person_can_mute"));
            }
        }

        return $settings;
    }
}
