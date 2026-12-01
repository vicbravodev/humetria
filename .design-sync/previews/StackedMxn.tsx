import { StackedMxn } from 'humetria';

// «MXN» after an amount in a StackedTable cell; it shows only on a phone (the card view), so at this width the amount stands alone.
export const InACell = () => (
    <p className="text-base tabular-nums">
        $7,968.28
        <StackedMxn />
    </p>
);
