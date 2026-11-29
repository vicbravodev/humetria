import {
    Bus,
    GraduationCap,
    LogOut,
    Sparkles,
    UserPlus,
    Utensils,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

/** How the list presents each template of Humetria (HumetriaTemplates): its icon and what it is for. */
const BLURBS: Record<string, { icon: LucideIcon; description: string }> = {
    training: {
        icon: GraduationCap,
        description:
            'Qué tan útil fue un curso, cómo estuvo el instructor y el índice de recomendación. Trae los campos Curso, Instructor y Empresa cliente.',
    },
    event: {
        icon: Sparkles,
        description:
            'Qué tal estuvo un evento de la empresa y qué cambiar para el siguiente.',
    },
    cafeteria: {
        icon: Utensils,
        description: 'Calidad, variedad, porciones y limpieza del comedor.',
    },
    transport: {
        icon: Bus,
        description:
            'Puntualidad y seguridad del transporte de personal, solo para quien lo usa.',
    },
    onboarding_30: {
        icon: UserPlus,
        description:
            'Cómo vive su primer mes quien acaba de entrar: inducción, puesto y equipo.',
    },
    exit: {
        icon: LogOut,
        description: 'Por qué se va la persona y qué recomendaría cambiar.',
    },
};

export function templateBlurb(key: string): {
    icon: LucideIcon;
    description: string;
} {
    return BLURBS[key] ?? { icon: Sparkles, description: '' };
}
