const CHOICES: { invoiced: boolean; name: string }[] = [
    { invoiced: false, name: 'Sin factura' },
    { invoiced: true, name: 'Con factura' },
];

/** Whether a line comes with its invoice (the XML) or only with the ticket. Options of 48 px, as the kind of request. */
export default function PortalInvoiceChoice({
    index,
    invoiced,
    onChange,
}: {
    index: number;
    invoiced: boolean;
    onChange: (invoiced: boolean) => void;
}) {
    return (
        <fieldset className="grid grid-cols-2 gap-2">
            <legend className="col-span-2 mb-2 text-sm font-medium">
                Comprobante
            </legend>
            {CHOICES.map((choice) => (
                <label key={choice.name} className="relative block">
                    <input
                        type="radio"
                        name={`expense-line-${index}-invoiced`}
                        checked={invoiced === choice.invoiced}
                        onChange={() => onChange(choice.invoiced)}
                        className="peer absolute inset-0 m-0 cursor-pointer opacity-0"
                    />
                    <span className="flex min-h-12 items-center justify-center rounded-lg border border-input bg-background px-2 text-center text-base transition-colors duration-150 ease-out peer-checked:border-2 peer-checked:border-primary peer-checked:bg-accent peer-checked:font-semibold peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-ring">
                        {choice.name}
                    </span>
                </label>
            ))}
        </fieldset>
    );
}
