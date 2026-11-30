import type { ComponentProps } from 'react';
import PesosInput from '@/components/humetria/pesos-input';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupInput,
    InputGroupText,
} from '@/components/ui/input-group';

/** The box of a FormField: pesos («$ … MXN»), a plain input, or one with a prefix inside it. */
export default function FormFieldInput({
    prefix,
    pesos: isPesos,
    ...control
}: ComponentProps<'input'> & { prefix: string | undefined; pesos: boolean }) {
    if (isPesos) {
        return <PesosInput {...control} />;
    }

    return prefix === undefined ? (
        <Input {...control} />
    ) : (
        // The prefix sits inside the box, as part of the address being typed.
        <InputGroup>
            <InputGroupText>{prefix}</InputGroupText>
            <InputGroupInput {...control} />
        </InputGroup>
    );
}
