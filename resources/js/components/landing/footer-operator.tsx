/** Who operates Humetría, by legal name; nothing while none is configured. */
export default function FooterOperator({
    name,
    address,
}: {
    name: string | null;
    address: string | null;
}) {
    if (name === null) {
        return null;
    }

    return (
        <p className="text-sm text-muted-foreground md:col-span-2">
            Humetría es operada por{' '}
            {[name, address].filter(Boolean).join(' · ')}
        </p>
    );
}
