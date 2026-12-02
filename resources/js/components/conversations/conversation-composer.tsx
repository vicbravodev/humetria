import type { InertiaFormProps } from '@inertiajs/react';
import { usePage } from '@inertiajs/react';
import { Paperclip, Send } from 'lucide-react';
import ChosenFile from '@/components/conversations/chosen-file';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { useConversationSend } from '@/hooks/use-conversation-send';
import type { ConversationDraft } from '@/types';

/** What WhatsApp takes from the console (AttachmentRules): the content decides, this only narrows the picker. */
const ACCEPT =
    'image/jpeg,image/png,application/pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,video/mp4,video/3gpp,audio/*';

/**
 * The box to write inside the 24 h: text up to 4,096 characters, or a file with its caption up to 1,024. A send the server
 * refuses keeps what was written, with the reason under it; one that goes out empties the box.
 */
export default function ConversationComposer({
    conversationId,
    draft,
}: {
    conversationId: string;
    draft: InertiaFormProps<ConversationDraft>;
}) {
    const { errors } = usePage().props;
    const { data, setData, processing } = draft;
    const send = useConversationSend(conversationId, draft);
    // The caption and a refused retry are the server's names, not the draft's.
    const error =
        draft.errors.body ??
        draft.errors.file ??
        errors['caption'] ??
        errors['retry'];

    return (
        <form
            onSubmit={send}
            className="flex flex-col gap-3 border-t px-4 py-4 md:px-6"
        >
            <Textarea
                aria-label={
                    data.file === null
                        ? 'Escribe un mensaje'
                        : 'Texto que acompaña el archivo'
                }
                placeholder={
                    data.file === null
                        ? 'Escribe un mensaje'
                        : 'Agrega un texto al archivo'
                }
                rows={2}
                maxLength={data.file === null ? 4096 : 1024}
                value={data.body}
                onChange={(event) => setData('body', event.target.value)}
                aria-invalid={error !== undefined}
                className="min-h-20"
            />
            <InputError message={error} />
            {data.file !== null && (
                <ChosenFile
                    file={data.file}
                    onRemove={() => setData('file', null)}
                />
            )}
            <div className="flex flex-wrap justify-between gap-3">
                <FileDropZone
                    look="button"
                    icon={Paperclip}
                    title="Adjuntar archivo"
                    accept={ACCEPT}
                    onFiles={([file]) => setData('file', file ?? null)}
                />
                <Button
                    type="submit"
                    disabled={
                        processing ||
                        (data.body.trim() === '' && data.file === null)
                    }
                >
                    <Send aria-hidden />
                    Enviar mensaje
                </Button>
            </div>
        </form>
    );
}
