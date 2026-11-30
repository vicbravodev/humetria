<?php

declare(strict_types=1);

namespace App\Modules\Telework\Http\Requests;

use App\Modules\Telework\Data\AddressData;
use App\Modules\Telework\Enums\MaritalStatus;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Models\Teleworker;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The data of numeral 5.1 that RH types to move an aspirant into the roster, and the real day the person started
 * teleworking (criterio C-05): not in the future, nor before the person's previous period ended. The job profile is not
 * here: it is the employee's job title, read from Organization.
 */
final class JoinRosterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-telework') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $zone = config()->string('app.display_timezone');
        $previous = $this->previousEnd();

        return [
            'started_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now($zone)->toDateString(), ...($previous === null ? [] : ['after_or_equal:'.$previous->setTimezone($zone)->toDateString()])],
            'marital_status' => ['required', Rule::enum(MaritalStatus::class)],
            'activities' => ['required', 'string', 'max:2000'],
            'contact_phone' => ['required', 'string', new PhoneNumber],
            'no_equipment_reason' => ['nullable', 'string', 'max:1000'],
            ...AddressRules::for(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('contact_phone');

        // In E.164, Mexican when it comes without a country; what is no number stays, for its rule to reject.
        if (is_string($phone)) {
            $this->merge(['contact_phone' => PhoneNumber::e164($phone) ?? $phone]);
        }
    }

    /** Now when the person started today; the start of that day, in the company's time zone, otherwise. */
    public function startedAt(): CarbonImmutable
    {
        $zone = config()->string('app.display_timezone');
        $day = CarbonImmutable::createFromFormat('Y-m-d', $this->string('started_on')->toString(), $zone)?->startOfDay() ?? CarbonImmutable::now();

        return $day->isSameDay(CarbonImmutable::now($zone)) ? CarbonImmutable::now() : $day->utc();
    }

    /** When the latest earlier period of the same person ended, if any; an aspirant who never joined has no period to overlap. */
    private function previousEnd(): ?CarbonImmutable
    {
        $id = $this->route('teleworker');
        $employee = is_string($id) && Str::isUuid($id) ? Teleworker::query()->find($id)?->employee_id : null;

        return $employee === null ? null : Teleworker::query()->where('employee_id', $employee)->where('status', TeleworkerStatus::Ended)->whereNotNull('started_at')->latest('ended_at')->first(['ended_at'])?->ended_at;
    }

    public function maritalStatus(): MaritalStatus
    {
        return $this->enum('marital_status', MaritalStatus::class) ?? MaritalStatus::Single;
    }

    public function home(): AddressData
    {
        return AddressData::fromInput($this->only(array_keys(AddressRules::for())));
    }
}
