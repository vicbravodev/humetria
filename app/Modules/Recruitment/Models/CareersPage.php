<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\CareersPageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What the company tells candidates on its public careers page, one per company: its proposal, three facts, its values,
 * its general benefits, the steps of its process and what its people say. A testimonial carries a real person's name and
 * words, so it is published only with the date that person gave consent (publishedTestimonials()). The team photos and the
 * centers live in their own tables.
 *
 * @phpstan-type Testimonial array{id: string, text: string, name: string, role: string, tenure: string|null, consent_at: string|null}
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $headline
 * @property string|null $pitch
 * @property list<array{value: string, label: string}> $facts
 * @property list<array{icon: string, title: string, text: string}> $values
 * @property list<string> $benefits
 * @property list<array{title: string, text: string|null, time: string}> $steps
 * @property list<Testimonial> $testimonials
 * @property string|null $cover_path
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'headline', 'pitch', 'facts', 'values', 'benefits', 'steps', 'testimonials', 'cover_path'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(CareersPageFactory::class)]
final class CareersPage extends Model
{
    /** @use HasFactory<CareersPageFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** The sections the settings count as «N de 7 secciones con contenido». The steps always have the default ones. */
    public const int SECTIONS = 7; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /**
     * Only the testimonials whose person gave consent: the public page shows nothing else.
     *
     * @return list<Testimonial>
     */
    public function publishedTestimonials(): array
    {
        return array_values(array_filter($this->testimonials, fn (array $testimonial): bool => $testimonial['consent_at'] !== null));
    }

    /** Cover, proposal, facts, values, benefits, team photos and published testimonials: how many the public page shows. */
    public function sectionsWithContent(int $photos): int
    {
        return count(array_filter([
            $this->cover_path !== null,
            $this->headline !== null || $this->pitch !== null,
            $this->facts !== [],
            $this->values !== [],
            $this->benefits !== [],
            $photos > 0,
            $this->publishedTestimonials() !== [],
        ]));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'facts' => 'array',
            'values' => 'array',
            'benefits' => 'array',
            'steps' => 'array',
            'testimonials' => 'array',
        ];
    }
}
