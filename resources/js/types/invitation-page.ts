import type { CompanyRoleKey } from './tenancy';

type PendingInvitation = {
    trade_name: string;
    /** The company's address, for its own sign-in. */
    slug: string;
    /** What the person joins as, written for display ("Te invitaron como RH de Acme"). */
    invited_as: string;
    /** Who sent it; null when no sender was recorded. */
    inviter: string | null;
    role: CompanyRoleKey;
    role_label: string;
    /** The account is a union: its invitation speaks of the padrón, not of evaluations. */
    union: boolean;
    email: string;
    name: string;
};

/** What the invitation link page receives: the state says what the person reaching it can do. */
export type InvitationPage = { token: string; passwordRules: string } & (
    | {
          state: 'invalid';
          trade_name: null;
          slug: null;
          invited_as: null;
          inviter: null;
          role: null;
          role_label: null;
          union: false;
          email: null;
          name: null;
      }
    | ({ state: 'new_account' } & PendingInvitation)
    | ({ state: 'sign_in' | 'confirm' | 'other_account' } & PendingInvitation)
);
