export type RoleKey = 'admin' | 'cataloger' | 'librarian' | 'network_librarian' | 'reader';

export type BadgeVariant = 'forest' | 'emerald' | 'copper' | 'crimson' | 'stone' | 'amber' | 'indigo';

export interface Role {
  id: number;
  key: RoleKey | string;
  displayName: string;
  shortLabel: string;
  badgeVariant: BadgeVariant;
  description?: string | null;
}

export interface BranchSummary {
  id: number;
  name: string;
  city?: string | null;
  address?: string | null;
}

export interface User {
  id: number;
  name: string;
  shortName: string;
  initials: string;
  email: string;
  dni?: string | null;
  isSuspended?: boolean;
  suspendedUntil?: string | null;
  role: Role;
  branch?: BranchSummary | null;
}

export interface AuthSession {
  user: User;
  token: string;
}
