import InputError from '@/components/humetria/input-error';

/** The page's signed ticket, and a field only a bot fills: hidden from people, from the keyboard and from screen readers. */
export default function SignupGuard({
    ticket,
    error,
}: {
    ticket: string;
    error?: string | undefined;
}) {
    return (
        <>
            <InputError message={error} />
            <input type="hidden" name="ticket" value={ticket} />
            <div aria-hidden className="sr-only">
                <label htmlFor="website">No llene este campo</label>
                <input
                    id="website"
                    type="text"
                    name="website"
                    tabIndex={-1}
                    autoComplete="off"
                />
            </div>
        </>
    );
}
