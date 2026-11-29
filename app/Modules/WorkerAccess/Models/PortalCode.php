<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * The short address of one page of the person's portal in one company (`/m/{code}`): the button of a WhatsApp notice takes its
 * variable only at the end, and the portal has the slug in the middle. The same code for everyone of the company, so it says
 * nothing of anyone and never opens anything: the page asks for the key or the session as always.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $route_name
 * @property string $code
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'route_name', 'code'])]
final class PortalCode extends Model
{
    use BelongsToCurrentTenant, HasVersion4Uuids;

    protected $table = 'worker_portal_codes';

    /** The code of a page of the person (a GET under `me/{tenant}` that needs nothing else) in the current company. */
    public static function for(string $routeName): string
    {
        $route = Route::getRoutes()->getByName($routeName);
        preg_match_all('/\{(\w+)(?::\w+)?\}/', $route?->uri() ?? '', $required);

        if ($route === null || ! str_starts_with($route->uri(), 'me/{tenant') || ! in_array('GET', $route->methods(), true) || $required[1] !== ['tenant']) {
            throw new InvalidArgumentException("[{$routeName}] is not a page of the person's portal.");
        }

        $tenantId = resolve(CurrentTenant::class)->id();

        // Two notices at once ask for it together: the second insert finds the first instead of failing.
        $code = self::query()->where('route_name', $routeName)->first(['code']);

        return ($code ?? self::query()->createOrFirst(['tenant_id' => $tenantId, 'route_name' => $routeName], ['code' => Str::random(24)]))->code;
    }

    /** The code, in whichever company it belongs to: the request that opens it comes from no company. */
    public static function findInAnyCompany(string $code): ?self
    {
        return self::query()->withoutGlobalScope('tenant')->where('code', $code)->first();
    }
}
