import { UserPlus } from 'lucide-react';
import { index } from '@/routes/tenant/onboarding';
import { show as settings } from '@/routes/tenant/onboarding/settings';
import type { NavItem, NavTenant } from '@/types';

/** «Ingresos», for whoever may view onboarding: the files of the new people, then the catalog of documents. */
export const onboardingNavItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.view_onboarding
        ? [
              {
                  title: 'Ingresos',
                  href: index(tenant.slug),
                  icon: UserPlus,
                  children: [
                      { title: 'Expedientes', href: index(tenant.slug) },
                      { title: 'Ajustes', href: settings(tenant.slug) },
                  ],
              },
          ]
        : [];
