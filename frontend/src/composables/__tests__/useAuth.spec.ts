import { describe, it, expect, beforeEach } from 'vitest';
import { useAuth } from '../useAuth';
import type { User } from '../../modules/identity/types/auth.types';

describe('useAuth Composable', () => {
  beforeEach(() => {
    localStorage.clear();
    const { logout } = useAuth();
    logout();
  });

  it('initial state without authenticated user has isAuthenticated=false and userRoleKey=reader', () => {
    const { isAuthenticated, userRoleKey, userRoleLabel, userRoleShortLabel, userShortName, userInitials } = useAuth();

    expect(isAuthenticated.value).toBe(false);
    expect(userRoleKey.value).toBe('reader');
    expect(userRoleLabel.value).toBe('Lector');
    expect(userRoleShortLabel.value).toBe('Lector');
    expect(userShortName.value).toBe('');
    expect(userInitials.value).toBe('U');
  });

  it('active session correctly maps UserDetailResource camelCase presentation helpers', () => {
    const { login, isAuthenticated, userRoleKey, userRoleLabel, userRoleShortLabel, userShortName, userInitials, userBranchId } = useAuth();

    const mockUser: User = {
      id: 10,
      name: 'Elena Vásquez Gómez',
      shortName: 'Elena V.',
      initials: 'EV',
      email: 'elena.vasquez@folium.org',
      role: {
        id: 2,
        key: 'cataloger',
        displayName: 'Jefe de Catalogación WEMI',
        shortLabel: 'Catalogador',
        badgeVariant: 'emerald',
        description: 'Especialista en metadatos'
      },
      branch: {
        id: 1,
        name: 'Sede Central',
        city: 'Lima',
        address: 'Av. Abancay'
      }
    };

    login(mockUser, 'test-jwt-token');

    expect(isAuthenticated.value).toBe(true);
    expect(userRoleKey.value).toBe('cataloger');
    expect(userRoleLabel.value).toBe('Jefe de Catalogación WEMI');
    expect(userRoleShortLabel.value).toBe('Catalogador');
    expect(userShortName.value).toBe('Elena V.');
    expect(userInitials.value).toBe('EV');
    expect(userBranchId.value).toBe(1);
  });

  it('canAccess allows admin unrestricted access across all permissions', () => {
    const { login, canAccess } = useAuth();

    const adminUser: User = {
      id: 1,
      name: 'Director Admin',
      shortName: 'Director A.',
      initials: 'DA',
      email: 'admin@folium.org',
      role: {
        id: 1,
        key: 'admin',
        displayName: 'Administrador General',
        shortLabel: 'Admin',
        badgeVariant: 'forest'
      }
    };

    login(adminUser);

    expect(canAccess(['cataloger'])).toBe(true);
    expect(canAccess(['librarian', 'network_librarian'])).toBe(true);
    expect(canAccess([])).toBe(true);
  });

  it('canAccess allows regular role only if present in allowedRoles', () => {
    const { login, canAccess } = useAuth();

    const librarianUser: User = {
      id: 3,
      name: 'Bibliotecario Sede',
      shortName: 'Bibliotecario S.',
      initials: 'BS',
      email: 'librarian@folium.org',
      role: {
        id: 3,
        key: 'librarian',
        displayName: 'Bibliotecario de Sede',
        shortLabel: 'Bibliotecario',
        badgeVariant: 'copper'
      },
      branch: { id: 1, name: 'Sede Lima' }
    };

    login(librarianUser);

    expect(canAccess(['librarian', 'network_librarian'])).toBe(true);
    expect(canAccess(['cataloger'])).toBe(false);
    expect(canAccess(['admin'])).toBe(false);
  });

  it('persists and clears user and token in localStorage during login and logout', () => {
    const { login, logout } = useAuth();

    const user: User = {
      id: 5,
      name: 'Test Persist',
      shortName: 'Test P.',
      initials: 'TP',
      email: 'persist@folium.test',
      role: {
        id: 5,
        key: 'reader',
        displayName: 'Lector',
        shortLabel: 'Lector',
        badgeVariant: 'stone'
      }
    };

    login(user, 'secret-auth-token');

    expect(localStorage.getItem('folium_user')).toBe(JSON.stringify(user));
    expect(localStorage.getItem('folium_token')).toBe('secret-auth-token');

    logout();

    expect(localStorage.getItem('folium_user')).toBeNull();
    expect(localStorage.getItem('folium_token')).toBeNull();
  });
});
