import { BookOpenText, MessageSquareWarning } from 'lucide-react';
import { settingsEntry } from '@/lib/settings-tools';
import { index as complaintCases, procedure } from '@/routes/tenant/complaints';
import { show as channel } from '@/routes/tenant/complaints/channel';
import type { NavItem, NavTenant } from '@/types';

/**
 * The channel for complaints and reports of NOM-035 (8.1 b): the cases of whoever handles them, and «Ajustes» with the
 * channel and who handles it for whoever manages it. A handler's start is its cases; a manager who handles none starts at
 * the channel.
 */
export const complaints = (tenant: NavTenant): NavItem => ({
    title: 'Quejas',
    href: tenant.can.handle_complaints
        ? complaintCases(tenant.slug)
        : channel(tenant.slug),
    icon: MessageSquareWarning,
    children: [
        ...(tenant.can.handle_complaints
            ? [{ title: 'Casos', href: complaintCases(tenant.slug) }]
            : []),
        ...settingsEntry(tenant, 'complaints'),
    ],
});

export const handlesOrManagesComplaints = (tenant: NavTenant): boolean =>
    tenant.can.handle_complaints || tenant.can.manage_complaint_channel;

/** What every handler holds besides handling: the start page and Humi, which open nothing of the company. */
const BASELINE = ['view_dashboard', 'use_assistant'];

/**
 * Whoever handles complaints and holds no other permission of the company, nor its channel (the template of the outside
 * handler, or a role of the company's own made the same): their cases are their whole menu, with no section of the
 * company around. It reads the whole `can`, so a permission added later keeps its page without touching this list.
 */
export const handlesCasesOnly = (tenant: NavTenant): boolean =>
    tenant.type !== 'union' &&
    tenant.can.handle_complaints &&
    !Object.entries(tenant.can).some(
        ([permission, granted]) =>
            granted &&
            permission !== 'handle_complaints' &&
            !BASELINE.includes(permission),
    );

/** The outside handler's whole menu (board 40): its cases and how they are handled, or nothing when it may no longer handle them. */
export const complaintCasesItems = (tenant: NavTenant): NavItem[] =>
    tenant.can.handle_complaints
        ? [
              {
                  title: 'Casos',
                  href: complaintCases(tenant.slug),
                  icon: MessageSquareWarning,
              },
              {
                  title: 'Cómo se atiende',
                  href: procedure(tenant.slug),
                  icon: BookOpenText,
              },
          ]
        : [];
