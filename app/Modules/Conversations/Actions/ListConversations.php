<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Actions;

use App\Modules\Conversations\Enums\InboxView;
use App\Modules\Conversations\Models\Conversation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class ListConversations
{
    public const int PER_PAGE = 25;

    /**
     * The conversations of a tab, the one with the newest message first, 25 at a time, those the search leaves (the contact, the
     * company or the phone, written however).
     *
     * @return LengthAwarePaginator<int, Conversation>
     */
    public function handle(InboxView $view, string $search): LengthAwarePaginator
    {
        return $this->of(Conversation::query()->matching(['contact_name', 'company'], $search, ['phone']), $view)
            ->orderByDesc('last_message_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * How many conversations each tab holds, in one query.
     *
     * @return array{all: int, unread: int, unanswered: int}
     */
    public function counts(): array
    {
        $row = Conversation::query()->toBase()
            ->selectRaw('count(*) as total, count(*) filter (where unread_count > 0) as unread, count(*) filter (where awaiting_reply) as unanswered')
            ->first();

        return [
            'all' => is_numeric($row?->total) ? (int) $row->total : 0,
            'unread' => is_numeric($row?->unread) ? (int) $row->unread : 0,
            'unanswered' => is_numeric($row?->unanswered) ? (int) $row->unanswered : 0,
        ];
    }

    /**
     * @param  Builder<Conversation>  $query
     * @return Builder<Conversation>
     */
    private function of(Builder $query, InboxView $view): Builder
    {
        return match ($view) {
            InboxView::All => $query,
            InboxView::Unread => $query->where('unread_count', '>', 0),
            InboxView::Unanswered => $query->where('awaiting_reply', true),
        };
    }
}
