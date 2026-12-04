import { SlashAddress } from 'humetria';

// In a narrow box the address breaks only after a slash, never inside a part (nor at a token's hyphens).
export const NarrowBox = () => (
    <div className="card w-64 p-4">
        <SlashAddress
            slot="kiosk-address"
            url="https://humetria.mx/a/planta-apodaca/kiosk/7f3k-q2mx-r9vd"
            className="font-mono text-sm"
        />
    </div>
);

// Wide enough, it is one line, without its scheme.
export const OneLine = () => (
    <SlashAddress slot="channel-address" url="https://humetria.mx/c/ACN-7K2Q" className="text-base font-semibold" />
);
