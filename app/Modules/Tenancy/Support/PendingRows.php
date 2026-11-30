<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Support;

use App\Data\PendingItem;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The rows of Pendientes as the page shows them: how long each has waited («hoy», «ayer», «hace 3 días») and when it falls
 * due («Vence mañana», «Vence el 3 dic»), in the company's day.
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
        $days = (int) CarbonImmutable::parse($since, $today->timezone)->diffInDays($today);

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
