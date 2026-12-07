import type { LucideIcon } from 'lucide-react';
import { EyeOff, Layers, ShieldCheck, UserPlus } from 'lucide-react';
import {
    TOOLS,
    type LandingTool,
    type ToolKey,
} from '@/components/landing/landing-tools';

export type FamilyKey = 'compliance' | 'listening' | 'talent' | 'operations';

/** A group of tools that answer the same need, so the tools read as four choices. */
export type LandingFamily = {
    key: FamilyKey;
    name: string;
    /** The name where a phone has no room for the whole one. */
    short: string;
    hint: string;
    icon: LucideIcon;
    tools: readonly [ToolKey, ...ToolKey[]];
};

const COMPLIANCE: LandingFamily = {
    key: 'compliance',
    name: 'Cumple la norma',
    short: 'Normas',
    hint: 'Cuestionarios y listas que pide la STPS',
    icon: ShieldCheck,
    tools: ['nom_035', 'nom_037', 'ley_silla'],
};

export const FAMILIES: readonly LandingFamily[] = [
    COMPLIANCE,
    {
        key: 'listening',
        name: 'Escucha a tu gente',
        short: 'Escucha',
        hint: 'Anónimo o con nombre, avisado de antemano',
        icon: EyeOff,
        tools: ['engagement', 'surveys', 'complaints'],
    },
    {
        key: 'talent',
        name: 'Talento',
        short: 'Talento',
        hint: 'Del candidato al primer día',
        icon: UserPlus,
        tools: ['recruitment', 'onboarding'],
    },
    {
        key: 'operations',
        name: 'Personas y sueldos',
        short: 'Operación',
        hint: 'Jornada, vacaciones, organigrama, compensación y gastos',
        icon: Layers,
        tools: ['attendance', 'leave', 'org_chart', 'compensation', 'expenses'],
    },
];

/** The class that dresses a family's things in its color (`.family-*` in app.css: `text-family`, `bg-family-soft`). */
export const FAMILY_CLASS: Record<FamilyKey, string> = {
    compliance: 'family-compliance',
    listening: 'family-listening',
    talent: 'family-talent',
    operations: 'family-operations',
};

/** The family's tools, in the family's order. */
export function familyTools(family: LandingFamily): LandingTool[] {
    return family.tools.flatMap((key) =>
        TOOLS.filter((tool) => tool.key === key),
    );
}

/** The family a tool belongs to. */
export function familyOf(tool: ToolKey): LandingFamily {
    return FAMILIES.find((family) => family.tools.includes(tool)) ?? COMPLIANCE;
}
