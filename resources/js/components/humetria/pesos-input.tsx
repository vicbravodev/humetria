import type { ComponentProps } from 'react';
import {
    InputGroup,
    InputGroupInput,
    InputGroupText,
} from '@/components/ui/input-group';

/**
 * A field for an amount in Mexican pesos: «$» before the number and «MXN» after it, typed as a plain number
 * («15000.50», no thousands separator). `className` goes to the group, for its border; everything else to the input.
 */
export default function PesosInput({
    className,
    ...props
}: ComponentProps<'input'>) {
    return (
        <InputGroup {...(className === undefined ? {} : { className })}>
            <InputGroupText>$</InputGroupText>
            <InputGroupInput
                inputMode="decimal"
                autoComplete="off"
                {...props}
            />
            <InputGroupText className="pr-4">MXN</InputGroupText>
        </InputGroup>
    );
}
