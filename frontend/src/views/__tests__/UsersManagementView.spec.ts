import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import UsersManagementView from '../UsersManagementView.vue';
import { useAuth } from '../../composables/useAuth';
import { apiService } from '../../services/api';

vi.mock('../../services/api', () => ({
  apiService: {
    getUsers: vi.fn(),
    getRoles: vi.fn(),
    getBranches: vi.fn(),
    createUser: vi.fn(),
    updateUser: vi.fn(),
    deleteUser: vi.fn(),
  }
}));

describe('UsersManagementView - Self-Action Prevention', () => {
  const currentAdmin = {
    id: 1,
    name: 'Directora Administradora',
    shortName: 'Directora A.',
    initials: 'DA',
    email: 'admin@folium.org',
    role: {
      id: 1,
      key: 'admin',
      displayName: 'Administrador General',
      shortLabel: 'Admin',
      badgeVariant: 'forest'
    },
    branch: { id: 1, name: 'Sede Central' }
  };

  const otherUser = {
    id: 2,
    name: 'Carlos Bibliotecario',
    shortName: 'Carlos B.',
    initials: 'CB',
    email: 'carlos@folium.org',
    role: {
      id: 3,
      key: 'librarian',
      displayName: 'Bibliotecario de Sede',
      shortLabel: 'Bibliotecario',
      badgeVariant: 'copper'
    },
    branch: { id: 1, name: 'Sede Central' }
  };

  beforeEach(() => {
    vi.clearAllMocks();
    const { login } = useAuth();
    login(currentAdmin as any);

    vi.mocked(apiService.getUsers).mockResolvedValue({ status: 'success', data: [currentAdmin, otherUser] } as any);
    vi.mocked(apiService.getRoles).mockResolvedValue({ status: 'success', data: [currentAdmin.role, otherUser.role] } as any);
    vi.mocked(apiService.getBranches).mockResolvedValue({ status: 'success', data: [currentAdmin.branch] } as any);
  });

  it('disables delete button for current active session user with aria-disabled and lock classes', async () => {
    const wrapper = mount(UsersManagementView, {
      global: {
        stubs: {
          Teleport: true,
          RouterLink: {
            template: '<a><slot /></a>'
          }
        }
      }
    });

    await flushPromises();

    // Find table rows in desktop view
    const rows = wrapper.findAll('tbody tr');
    expect(rows.length).toBe(2);

    // Row 1 is currentAdmin (id: 1)
    const selfRow = rows[0];
    expect(selfRow.text()).toContain('Directora Administradora');
    expect(selfRow.text()).toContain('(Tú)');

    const selfDeleteBtn = selfRow.find('button[aria-label^="Revocar credenciales"]');
    expect(selfDeleteBtn.exists()).toBe(true);
    expect(selfDeleteBtn.attributes('disabled')).toBeDefined();
    expect(selfDeleteBtn.attributes('aria-disabled')).toBe('true');
    expect(selfDeleteBtn.classes()).toContain('opacity-30');
    expect(selfDeleteBtn.classes()).toContain('pointer-events-none');
    expect(selfDeleteBtn.classes()).toContain('cursor-not-allowed');

    // Row 2 is otherUser (id: 2)
    const otherRow = rows[1];
    expect(otherRow.text()).toContain('Carlos Bibliotecario');

    const otherDeleteBtn = otherRow.find('button[aria-label^="Revocar credenciales"]');
    expect(otherDeleteBtn.exists()).toBe(true);
    expect(otherDeleteBtn.attributes('disabled')).toBeUndefined();
    expect(otherDeleteBtn.attributes('aria-disabled')).toBe('false');
    expect(otherDeleteBtn.classes()).not.toContain('opacity-30');
    expect(otherDeleteBtn.classes()).not.toContain('pointer-events-none');
  });

  it('shows suspension badge, includes DNI input, and validates fields reactively (RF7.1)', async () => {
    const suspendedUser = {
      ...otherUser,
      id: 3,
      name: 'Lector Suspendido',
      email: 'suspended@folium.org',
      dni: '77889900',
      isSuspended: true
    };
    vi.mocked(apiService.getUsers).mockResolvedValue({
      status: 'success',
      data: [currentAdmin, suspendedUser]
    } as any);

    const wrapper = mount(UsersManagementView, {
      global: {
        stubs: {
          Teleport: true,
          RouterLink: { template: '<a><slot /></a>' }
        }
      }
    });
    await flushPromises();

    expect(wrapper.text()).toContain('Suspendido');
    expect(wrapper.text()).toContain('77889900');

    // Open Create User modal and check DNI input + reactive validation
    await wrapper.find('button[aria-label="Registrar nuevo usuario o personal"]').trigger('click');
    await flushPromises();

    expect(wrapper.find('#user-dni').exists()).toBe(true);

    const emailInput = wrapper.find('#user-email');
    await emailInput.setValue('correo-invalido');
    await emailInput.trigger('blur');
    await flushPromises();

    expect(wrapper.text()).toContain('Ingresa un correo electrónico válido.');
    expect(apiService.createUser).not.toHaveBeenCalled();
  });
});
