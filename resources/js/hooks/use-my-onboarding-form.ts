import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { update } from '@/routes/portal/onboarding/data';
import type { MyContractData, MyIdentity } from '@/types';

export type BeneficiaryRow = {
    name: string;
    relationship: string;
    percent: string;
};

export type MyOnboardingForm = {
    curp: string;
    rfc: string;
    nss: string;
    gender_confirmed: 'yes' | 'no' | '';
    marital_status: string;
    nationality: string;
    address: string;
    beneficiaries: BeneficiaryRow[];
};

const EMPTY_ROW: BeneficiaryRow = { name: '', relationship: '', percent: '' };

function answer(confirmed: boolean | null): 'yes' | 'no' | '' {
    if (confirmed === null) {
        return '';
    }

    return confirmed ? 'yes' : 'no';
}

/** What the person has saved, as the fields start. */
function startingData(
    identity: MyIdentity,
    contract: MyContractData,
): MyOnboardingForm {
    return {
        curp: identity.curp ?? '',
        rfc: identity.rfc ?? '',
        nss: identity.nss ?? '',
        gender_confirmed: answer(contract.genderConfirmed),
        marital_status: contract.maritalStatus ?? '',
        nationality: contract.nationality ?? '',
        address: contract.address ?? '',
        beneficiaries:
            contract.beneficiaries.length === 0
                ? [EMPTY_ROW]
                : contract.beneficiaries.map((row) => ({
                      ...row,
                      percent: String(row.percent),
                  })),
    };
}

/** «Guardar mis datos» of «Mi ingreso»: what the person has saved, as the fields start, and how to send it. */
export function useMyOnboardingForm(
    slug: string,
    identity: MyIdentity,
    contract: MyContractData,
) {
    const form = useForm<MyOnboardingForm>(startingData(identity, contract));

    // A CURP that arrives after the form started (read from the PDF they just handed in) fills the field while it is
    // empty, once: what the person types afterwards is theirs.
    const [known, setKnown] = useState(identity.curp);
    if (identity.curp !== known) {
        setKnown(identity.curp);
        if (identity.curp !== null && form.data.curp === '') {
            form.setData('curp', identity.curp);
        }
    }

    /**
     * Sends every field, whichever step the person saves from; `onError` hears what came back wrong, `onSuccess` that it
     * was saved.
     */
    const submit = (
        onError?: (errors: Record<string, string>) => void,
        onSuccess?: () => void,
    ) => {
        // A row left blank is no beneficiary.
        form.transform((data) => ({
            ...data,
            beneficiaries: data.beneficiaries.filter(
                (row) =>
                    row.name.trim() !== '' ||
                    row.relationship.trim() !== '' ||
                    row.percent.trim() !== '',
            ),
        }));
        form.put(update.url(slug), {
            preserveScroll: true,
            ...(onError === undefined ? {} : { onError }),
            ...(onSuccess === undefined ? {} : { onSuccess }),
        });
    };

    const addRow = () =>
        form.setData('beneficiaries', [...form.data.beneficiaries, EMPTY_ROW]);

    const setRow = (index: number, row: BeneficiaryRow) =>
        form.setData(
            'beneficiaries',
            form.data.beneficiaries.map((current, at) =>
                at === index ? row : current,
            ),
        );

    return { form, submit, addRow, setRow };
}
