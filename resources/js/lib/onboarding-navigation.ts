import { UserPlus } from 'lucide-react';
import { settingsEntry } from '@/lib/settings-tools';
import { index } from '@/routes/tenant/onboarding';
import type { NavItem, NavTenant } from '@/types';

/** «Ingresos», for whoever may view onboarding: the files of the new people, then the catalog of documents in «Ajustes». */
export const onboardingNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_onboarding
        ? [
              {
                  title: 'Ingresos',
                  href: index(tenant.slug),
                  icon: UserPlus,
                  children: [
                      { title: 'Expedientes', href: index(tenant.slug) },
                      ...settingsEntry(tenant, 'onboarding'),
                  ],
              },
          ]
        : [];
