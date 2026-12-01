<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Data\PendingItem;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The rows of Pendientes as the page shows them: how long each has waited («hoy», «ayer», «hace 3 días») and when it falls
 * due («Vence mañana», «Vence el 3 dic»), in the day of app.display_timezone, the zone most sources date their rows in.
 */
final readonly class PendingRows
{
    /**
     * @param  LengthAwarePaginator<int, PendingItem>  $items
     * @return LengthAwarePaginator<int, array{tool: string, title: string, subject: string|null, detail: string|null, since: string, dueOn: string|null, href: string, action: string}>
     */
    public function present(LengthAwarePaginator $items): LengthAwarePaginator
    {
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->startOfDay();

        return $items->through(fn (PendingItem $item): array => [
            'tool' => $item->tool,
            'title' => $item->title,
            'subject' => $item->subject,
            'detail' => $item->detail,
            'since' => self::waited($today, $item->since),
            'dueOn' => $item->dueOn === null ? null : self::due($today, $item->dueOn),
            'href' => $item->href,
            'action' => $item->action,
        ]);
    }

    private static function waited(CarbonImmutable $today, string $since): string
    {
        // Asistencia dates a row in the company's own zone (it never reads the display one): east of Mexico City that day
        // can already be tomorrow here, and a row that arrived today never waited «hace -1 días».
        $days = max(0, (int) CarbonImmutable::parse($since, $today->timezone)->diffInDays($today));

        return match ($days) {
            0 => 'hoy',
            1 => 'ayer',
            default => "hace {$days} días",
        };
    }

    private static function due(CarbonImmutable $today, string $dueOn): string
    {
        $due = CarbonImmutable::parse($dueOn, $today->timezone);

        return match (true) {
            $due->equalTo($today) => 'Vence hoy',
            $due->equalTo($today->addDay()) => 'Vence mañana',
            default => ($due->lessThan($today) ? 'Venció el ' : 'Vence el ').str_replace('.', '', $due->isoFormat($due->year === $today->year ? 'D MMM' : 'D MMM YYYY')),
        };
    }
}
