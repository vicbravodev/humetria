<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\Offer;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A step of an offer that sends nothing else: sending it or withdrawing it is managing vacancies, approving it is «Aprobar
 * ofertas». An offer of another company is a 404.
 */
final class OfferActionRequest extends FormRequest
{
    private ?Offer $offer = null;

    public function authorize(): bool
    {
        $permission = $this->route()?->getName() === 'tenant.recruitment.offers.approve' ? 'approve-offers' : 'manage-vacancies';

        if ($this->user()?->can($permission) !== true) {
            return false;
        }

        $offer = $this->route('offer');
        $this->offer = (is_string($offer) ? Offer::query()->whereKey($offer)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function offer(): Offer
    {
        return $this->offer ?? abort(404);
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
