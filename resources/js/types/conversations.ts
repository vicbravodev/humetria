/** The tabs of the list of conversations. */
export type InboxView = 'all' | 'unread' | 'unanswered';

export type InboxFilters = { view: InboxView; q: string };

/** A conversation in the list: who, what its last message says and when, and what it waits for. */
export type InboxRow = {
    id: string;
    company: string;
    contact_name: string;
    /** Its last message: its text, or what it carries («Imagen», a file's name); null before any. */
    preview: string | null;
    /** The hour today, «Ayer» or the day («28 nov»). */
    time: string;
    unread: number;
    awaiting_reply: boolean;
    window_open: boolean;
    closed: boolean;
};

/** The conversation open: its header and what may be sent now. */
export type OpenConversation = {
    id: string;
    company: string;
    contact_name: string;
    /** E.164. */
    phone: string;
    /** The demo request it shows now; null once that request is gone. */
    request: { id: string; status: string } | null;
    unread: number;
    /** Minutes left of the 24 h after the person's last message; null once it closed. */
    window_minutes_left: number | null;
    /** Why no text nor file can go out now; null when they can. */
    refusal: string | null;
    /** Only once the window closed: the resume template's words, and why it cannot go out yet (null when it can). */
    resume: { preview: string | null; refusal: string | null } | null;
};

export type MessageFile = {
    name: string | null;
    size: number | null;
    /** Where it is served; null while it downloads or when it could not. */
    url: string | null;
    failed: boolean;
};

export type MessageStatus =
    | 'pending'
    | 'sent'
    | 'delivered'
    | 'read'
    | 'failed';

export type MessageType =
    | 'text'
    | 'template'
    | 'image'
    | 'document'
    | 'audio'
    | 'video'
    | 'button'
    | 'unsupported';

export type MessageRow = {
    id: string;
    direction: 'inbound' | 'outbound';
    type: MessageType;
    body: string | null;
    /** «10:02», in Mexico City time. */
    time: string;
    /** «Hoy», «Ayer» or «28 nov». */
    day: string;
    status: MessageStatus;
    failure_cause: string | null;
    retryable: boolean;
    automatic: boolean;
    file: MessageFile | null;
};

/** «Escribir por WhatsApp» from a demo request without a conversation. */
export type StartOffer = {
    demo_request_id: string;
    company: string;
    contact_name: string;
    request_status: string;
    /** The first template, in the words the person will read. */
    preview: string | null;
    /** Why it cannot go out now; null when it can. */
    refusal: string | null;
};

/** The conversation of a demo request, for its button in the demo console. */
export type ConversationBadge = {
    id: string | null;
    unread: number;
    /** Why one cannot start now; null when it can (or when there is one). */
    refusal: string | null;
};

/** What the staff is writing: the text, or the caption of the file chosen. */
export type ConversationDraft = { body: string; file: File | null };

/** «Mis avisos» of whoever looks: how they hear of a new message. */
export type NoticePreferences = {
    email: boolean;
    browser: boolean;
    whatsapp: boolean;
    /** E.164, or null while none was given. */
    whatsapp_phone: string | null;
    /** False while WhatsApp is off in this deployment: no switch for it. */
    whatsapp_offered: boolean;
    /** False while Meta has not approved the template of the notice: it can be turned on, and nothing goes yet. */
    whatsapp_approved: boolean;
};
