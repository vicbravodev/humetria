<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Conversations\Actions\RetryMessage;
use App\Modules\Conversations\Actions\SendAttachment;
use App\Modules\Conversations\Actions\SendReply;
use App\Modules\Conversations\Exceptions\AttachmentRefused;
use App\Modules\Conversations\Exceptions\CannotSend;
use App\Modules\Conversations\Http\Requests\AttachToConversationRequest;
use App\Modules\Conversations\Http\Requests\ReplyConversationRequest;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\ConversationMessage;
use App\Modules\Conversations\Support\ConversationFiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What the staff sends in a conversation, and its files. A send the rules refuse (the window closed while the screen was open)
 * comes back as an error of its field, with its reason: the page keeps what was written.
 */
final class ConversationMessageController extends Controller
{
    public function reply(ReplyConversationRequest $request, Conversation $conversation, SendReply $reply): RedirectResponse
    {
        try {
            $reply->handle($conversation, $request->body(), $this->userId($request));
        } catch (CannotSend $refused) {
            throw ValidationException::withMessages(['body' => $refused->getMessage()]);
        }

        return back();
    }

    public function attach(AttachToConversationRequest $request, Conversation $conversation, SendAttachment $attach): RedirectResponse
    {
        try {
            $attach->handle($conversation, $request->media(), $request->caption(), $this->userId($request));
        } catch (AttachmentRefused|CannotSend $refused) {
            throw ValidationException::withMessages(['file' => $refused->getMessage()]);
        }

        return back();
    }

    public function retry(Request $request, ConversationMessage $message, RetryMessage $retry): RedirectResponse
    {
        Gate::authorize('attend-conversations');

        try {
            $retry->handle($message, $this->userId($request));
        } catch (CannotSend $refused) {
            throw ValidationException::withMessages(['retry' => $refused->getMessage()]);
        }

        return back();
    }

    public function file(ConversationMessage $message, ConversationFiles $files): StreamedResponse
    {
        Gate::authorize('attend-conversations');

        return $files->stream($message);
    }

    private function userId(Request $request): int
    {
        return $request->user()->id ?? abort(401);
    }
}
