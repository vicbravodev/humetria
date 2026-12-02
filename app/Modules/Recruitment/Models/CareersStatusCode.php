<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\CareersStatusCodeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The short address of a company's status page for candidates (`/m/{code}`, H21): the button of a WhatsApp takes its variable
 * only at the end. One per company, the same for every candidate, so it says nothing of anyone and opens nothing: the page asks
 * for a new link by mail. Never a one-use token inside a WhatsApp.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'code'])]
#[UseFactory(CareersStatusCodeFactory::class)]
final class CareersStatusCode extends Model
{
    /** @use HasFactory<CareersStatusCodeFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    protected $table = 'recruitment_status_codes';

    /** The code of the current company, made the first time it is asked for. */
    public static function for(): string
    {
        // Two messages at once ask for it together: the second insert finds the first instead of failing.
        $code = self::query()->first(['code']);

        return ($code ?? self::query()->createOrFirst(['tenant_id' => resolve(CurrentTenant::class)->id()], ['code' => Str::random(24)]))->code;
    }

    /** The code, in whichever company it belongs to: the request that opens it comes from no company. */
    public static function findInAnyCompany(string $code): ?self
    {
        return self::query()->withoutGlobalScope('tenant')->where('code', $code)->first();
    }
}
