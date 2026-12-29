import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import LoginModal from '../LoginModal.vue';
import { apiService } from '../../services/api';

vi.mock('../../services/api', () => ({
  apiService: {
    login: vi.fn(),
    register: vi.fn(),
  },
}));

const sampleBranches = [
  { id: 1, name: 'Sede Central' },
  { id: 2, name: 'Sede Norte' },
];

describe('LoginModal.vue', () => {
  beforeEach(() => {
    vi.clearAllMocks();
  });

  it('opens on the register tab with context message and submits reader registration', async () => {
    const mockResponse = {
      status: 'created',
      token: 'tok-123',
      user: {
        id: 42,
        name: 'Ana Torres',
        dni: '45678912',
        email: 'ana@correo.com',
        role: { id: 5, key: 'reader', displayName: 'Lector Registrado' },
        branch: { id: 2, name: 'Sede Norte' },
      },
    };
    vi.mocked(apiService.register).mockResolvedValueOnce(mockResponse);

    const wrapper = mount(LoginModal, {
      props: {
        isOpen: true,
        initialTab: 'register',
        contextMessage: 'Regístrate para solicitar el préstamo.',
        branches: sampleBranches,
        defaultBranchId: 2,
      },
      global: {
        stubs: {
          Teleport: true,
        },
      },
    });

    expect(wrapper.text()).toContain('Crear Cuenta de Lector');
    expect(wrapper.text()).toContain('Regístrate para solicitar el préstamo.');

    await wrapper.find('#register-name').setValue('Ana Torres');
    await wrapper.find('#register-dni').setValue('45678912');
    await wrapper.find('#register-branch').setValue('2');
    await wrapper.find('#register-email').setValue('ana@correo.com');
    await wrapper.find('#register-password').setValue('secret123');
    await wrapper.find('#register-password-confirm').setValue('secret123');

    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(apiService.register).toHaveBeenCalledWith({
      name: 'Ana Torres',
      dni: '45678912',
      branch_id: 2,
      email: 'ana@correo.com',
      password: 'secret123',
      password_confirmation: 'secret123',
    });
    expect(wrapper.emitted('login-success')?.[0]).toEqual([mockResponse]);
    expect(wrapper.emitted('close')).toBeTruthy();
  });

  it('requires DNI and branch selection in register form', async () => {
    const wrapper = mount(LoginModal, {
      props: {
        isOpen: true,
        initialTab: 'register',
        branches: sampleBranches,
      },
      global: {
        stubs: {
          Teleport: true,
        },
      },
    });

    await wrapper.find('#register-name').setValue('Ana Torres');
    await wrapper.find('#register-email').setValue('ana@correo.com');
    await wrapper.find('#register-password').setValue('secret123');
    await wrapper.find('#register-password-confirm').setValue('secret123');

    const submitBtn = wrapper.find('button[type="submit"]');
    expect(submitBtn.attributes('disabled')).toBeDefined();
  });
});
