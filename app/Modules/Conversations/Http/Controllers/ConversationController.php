<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Conversations\Actions\ListConversations;
use App\Modules\Conversations\Actions\OpenConversation;
use App\Modules\Conversations\Actions\ReadConversation;
use App\Modules\Conversations\Actions\ResumeConversation;
use App\Modules\Conversations\Actions\SaveNotificationPreferences;
use App\Modules\Conversations\Actions\StartConversation;
use App\Modules\Conversations\Enums\InboxView;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Http\Requests\SaveNoticesRequest;
use App\Modules\Conversations\Http\Requests\StartConversationRequest;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Support\ConversationPages;
use App\Modules\Demos\Contracts\DemoLeads;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Inertia\Support\Header;

final class ConversationController extends Controller
{
    /**
     * The list and, beside it, the conversation shown (`c`, or the one of the demo request `request`) or the start from that
     * request. A visit that shows a conversation opens it before its messages are read: read, in the audit, the team's notices
     * rearmed. The screen's own refresh (the poll, a send, older messages) is a partial reload and opens nothing again.
     */
    public function index(Request $request, ListConversations $list, ConversationPages $pages, OpenConversation $open, DemoLeads $leads): Response
    {
        Gate::authorize('attend-conversations');

        $view = InboxView::tryFrom($request->string('view')->toString()) ?? InboxView::All;
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $requestId = $request->string('request')->toString();
        $conversation = $this->shown($request->string('c')->toString(), $requestId);

        if ($conversation !== null && $request->header(Header::PARTIAL_COMPONENT) !== 'conversations/index') {
            $open->handle($conversation, $this->userId($request));
            $conversation->refresh();
        }

        $lead = $conversation === null && Str::isUuid($requestId) ? $leads->find($requestId) : null;

        return Inertia::render('conversations/index', [
            'filters' => ['view' => $view->value, 'q' => $search],
            'offered' => $pages->offered(),
            'counts' => fn (): array => $list->counts(),
            // Its links keep the tab and the search, never the conversation: turning a page of the list opens nothing.
            'inbox' => fn () => $pages->rows($list->handle($view, $search)->appends(array_filter(['view' => $view === InboxView::All ? null : $view->value, 'q' => $search]))),
            'conversation' => fn (): ?array => $conversation === null ? null : $pages->conversation($conversation),
            'messages' => fn () => $conversation === null ? null : $pages->messages($conversation, $request->integer('older')),
            'start' => fn (): ?array => $lead === null ? null : $pages->start($lead),
            // «Mis avisos»: asked for when its card opens, never with the page.
            'notices' => Inertia::optional(fn (): array => $pages->notices($this->userId($request))),
        ]);
    }

    /** The address of one conversation: the screen with it open. */
    public function open(Conversation $conversation): RedirectResponse
    {
        Gate::authorize('attend-conversations');

        return to_route('conversations.index', ['c' => $conversation->id]);
    }

    /** The screen saw a new message of the person while open and in view: nothing is unread, and the messages refresh. */
    public function read(Conversation $conversation, ReadConversation $read): RedirectResponse
    {
        Gate::authorize('attend-conversations');

        $read->handle($conversation);

        return back();
    }

    public function start(StartConversationRequest $request, StartConversation $start): RedirectResponse
    {
        try {
            $conversation = $start->handle($request->demoRequestId(), $this->userId($request));
        } catch (ModelNotFoundException) {
            throw ValidationException::withMessages(['demo_request_id' => 'Esa solicitud de demo ya no existe.']);
        } catch (CannotSend $refused) {
            throw ValidationException::withMessages(['demo_request_id' => $refused->getMessage()]);
        }

        return to_route('conversations.index', ['c' => $conversation->id]);
    }

    public function resume(Request $request, Conversation $conversation, ResumeConversation $resume): RedirectResponse
    {
        Gate::authorize('attend-conversations');

        try {
            $resume->handle($conversation, $this->userId($request));
        } catch (CannotSend $refused) {
            throw ValidationException::withMessages(['resume' => $refused->getMessage()]);
        }

        return back();
    }

    /** «Mis avisos» of whoever saves them. */
    public function notices(SaveNoticesRequest $request, SaveNotificationPreferences $save): RedirectResponse
    {
        $save->handle($this->userId($request), $request->boolean('email'), $request->boolean('browser'), $request->boolean('whatsapp'), $request->phone());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Avisos guardados.']);

        return back();
    }

    /** By its id, or as the conversation of a demo request; nothing for an address that names none. */
    private function shown(string $id, string $requestId): ?Conversation
    {
        return match (true) {
            Str::isUuid($id) => Conversation::query()->find($id),
            Str::isUuid($requestId) => Conversation::query()->where('demo_request_id', $requestId)->first(),
            default => null,
        };
    }

    private function userId(Request $request): int
    {
        return $request->user()->id ?? abort(401);
    }
}
