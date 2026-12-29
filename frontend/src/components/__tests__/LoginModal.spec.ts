import { describe, it, expect, beforeEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import LoginModal from '../LoginModal.vue';
import { apiService } from '../../services/api';

const branches = [
  { id: 1, name: 'Sede Lima Central' },
  { id: 2, name: 'Sede Cusco' }
];

describe('LoginModal authentication & registration flows', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  const mountModal = (props = {}) =>
    mount(LoginModal, {
      props: {
        isOpen: true,
        branches,
        defaultBranchId: 1,
        ...props
      },
      global: {
        stubs: {
          Teleport: true
        }
      }
    });

  it('validates login email format and submits valid credentials', async () => {
    const loginSpy = vi.spyOn(apiService, 'login').mockResolvedValue({
      status: 'success',
      token: 'tok-123',
      user: { id: 1, name: 'Admin', role: { key: 'admin' } }
    });

    const wrapper = mountModal();
    const emailInput = wrapper.find('input[type="email"]');
    const passwordInput = wrapper.find('input[type="password"]');

    // Invalid email triggers validation error and prevents submit
    await emailInput.setValue('invalid-email');
    await emailInput.trigger('blur');
    await passwordInput.setValue('password');
    await wrapper.find('form').trigger('submit.prevent');
    expect(wrapper.text()).toContain('Ingresa un formato de correo electrónico válido.');
    expect(loginSpy).not.toHaveBeenCalled();

    // Valid email with multiple '@' or trailing dot is also rejected
    await emailInput.setValue('a@b@c.com');
    expect(wrapper.text()).toContain('Ingresa un formato de correo electrónico válido.');

    await emailInput.setValue('user@domain.');
    expect(wrapper.text()).toContain('Ingresa un formato de correo electrónico válido.');

    // Valid credentials submit cleanly
    await emailInput.setValue('admin@folium.org');
    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(loginSpy).toHaveBeenCalledWith({
      email: 'admin@folium.org',
      password: 'password'
    });
    expect(wrapper.emitted('login-success')).toBeTruthy();
    expect(wrapper.emitted('close')).toBeTruthy();
  });

  it('displays server error when login fails', async () => {
    vi.spyOn(apiService, 'login').mockRejectedValue({
      data: { message: 'Credenciales inválidas' }
    });

    const wrapper = mountModal();
    await wrapper.find('input[type="email"]').setValue('bad@folium.org');
    await wrapper.find('input[type="password"]').setValue('wrongpass');
    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(wrapper.text()).toContain('Credenciales inválidas');
    expect(wrapper.emitted('login-success')).toBeFalsy();
  });

  it('switches to register tab, validates fields, and registers a reader', async () => {
    const registerSpy = vi.spyOn(apiService, 'register').mockResolvedValue({
      status: 'created',
      token: 'reader-tok',
      user: { id: 9, name: 'Ana Torres', role: { key: 'reader' } }
    });

    const wrapper = mountModal({ initialTab: 'login', isOpen: false });
    await wrapper.setProps({ isOpen: true });
    const registerToggle = wrapper.findAll('button').find(b => b.text().includes('Crea tu cuenta de lector'));
    expect(registerToggle).toBeTruthy();
    await registerToggle!.trigger('click');

    // Fill valid registration data
    await wrapper.find('#register-name').setValue('Ana Torres');
    await wrapper.find('#register-dni').setValue('71234567');
    await wrapper.find('#register-email').setValue('ana@folium.org');
    await wrapper.find('#register-password').setValue('secret12');
    await wrapper.find('#register-password-confirm').setValue('mismatch');
    await wrapper.find('form').trigger('submit.prevent');
    expect(wrapper.text()).toContain('Las contraseñas no coinciden.');
    expect(registerSpy).not.toHaveBeenCalled();

    // Fix password confirmation and submit
    await wrapper.find('#register-password-confirm').setValue('secret12');
    await wrapper.find('form').trigger('submit.prevent');
    await flushPromises();

    expect(registerSpy).toHaveBeenCalledWith({
      name: 'Ana Torres',
      dni: '71234567',
      branch_id: 1,
      email: 'ana@folium.org',
      password: 'secret12',
      password_confirmation: 'secret12'
    });
    expect(wrapper.emitted('login-success')).toBeTruthy();
    expect(wrapper.emitted('close')).toBeTruthy();
  });
});
