<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Data;

use App\Modules\Tenancy\Enums\TenantType;
use Illuminate\Support\Str;

/**
 * A company as other modules show it. `modules` is what limits it: null when nothing does (it has no plan and a person took
 * nothing from it), otherwise the only modules it may use; `stopped('seating')` is the question every portal, device and job
 * asks before it works for a company, next to being blocked. A blocked company may not be used: its portals, devices and jobs do not operate. It is
 * blocked when it is suspended or archived, and also read only (a person's decision, or its trial or term ran out): then its
 * people still read and export in the panel, but nothing operates.
 * Its logo goes on the emails its people get; without one, they show its name.
 */
final readonly class CompanySummary
{
    /** The small words between the ones that name a company, left out of its initials. */
    private const array SMALL_WORDS = ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'e'];

    /**
     * @param  string  $slug  Its address under /admin/, for links into it.
     * @param  string|null  $brandColor  Its accent as #rrggbb, or null for Humetría's.
     * @param  CompanyLogo|null  $darkLogo  Its logo for dark mode, when it has one.
     * @param  list<string>|null  $modules  the keys of the modules it may use; null, all of them.
     * @param  CompanyAppIcon|null  $appIcon  The icon of its app; null keeps Humetría's.
     * @param  string|null  $appShortName  The name it gave its app's icon; null cuts its trade name (shortName()).
     * @param  string|null  $senderName  The name its emails go out in; null is its trade name (sender()).
     * @param  string|null  $replyTo  Where its people's replies go: only an address someone confirmed; null, to the platform.
     * @param  bool  $replyToPending  Whether an address for replies waits for someone to open its link.
     */
    public function __construct(public string $id, public string $tradeName, public string $slug, public bool $blocked, public ?CompanyLogo $logo = null, public TenantType $type = TenantType::Company, public bool $readOnly = false, public ?array $modules = null, public ?string $brandColor = null, public ?CompanyLogo $darkLogo = null, public ?CompanyAppIcon $appIcon = null, public ?string $appShortName = null, public ?string $senderName = null, public ?string $replyTo = null, public bool $replyToPending = false) {}

    /** The name its emails go out in: the one it gave, or its trade name. */
    public function sender(): string
    {
        return $this->senderName ?? $this->tradeName;
    }

    /** The name under its app's icon: the one it gave, or its trade name cut to 12 characters (the manifest, the shell, iOS). */
    public function shortName(): string
    {
        return $this->appShortName ?? self::shortNameOf($this->tradeName);
    }

    /** A trade name cut to the 12 characters that fit under an icon: the short name of a company that gave none. */
    public static function shortNameOf(string $tradeName): string
    {
        return Str::limit($tradeName, 12, '');
    }

    /** "Autopartes Demo" → "AD": the first letters of its first two words, where its emails have no logo. */
    public function initials(): string
    {
        return self::initialsOf($this->tradeName);
    }

    /**
     * The first letters of the first two words that name it: «Limonar del Pacífico» is LP, not LD. A note in parentheses
     * («IDHYAL (prueba)») and signs («&», «"») are not part of the name.
     */
    public static function initialsOf(string $name): string
    {
        $bare = trim(preg_replace('/\([^)]*\)/u', ' ', $name) ?? $name);
        $all = array_values(array_filter(
            array_map(fn (string $word): string => preg_replace('/[^\p{L}\p{N}]/u', '', $word) ?? $word, preg_split('/\s+/', $bare === '' ? $name : $bare) ?: []),
            fn (string $word): bool => $word !== '',
        ));
        $naming = array_values(array_filter($all, fn (string $word): bool => ! in_array(mb_strtolower($word), self::SMALL_WORDS, true)));
        $words = array_slice($naming === [] ? $all : $naming, 0, 2);

        return mb_strtoupper(implode('', array_map(fn (string $word): string => mb_substr($word, 0, 1), $words)));
    }

    /** Whether the company has the module (its key as in the catalog: attendance, nom035, nom037, seating, complaints…). */
    public function allows(string $module): bool
    {
        return $this->modules === null || in_array($module, $this->modules, true);
    }

    /** Whether a portal, device or job of the module must not work for this company: it is blocked, or it does not have the module. */
    public function stopped(string $module): bool
    {
        return $this->blocked || ! $this->allows($module);
    }

    public function isUnion(): bool
    {
        return $this->type === TenantType::Union;
    }
}
