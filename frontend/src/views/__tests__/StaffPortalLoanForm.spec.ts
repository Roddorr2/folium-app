import { describe, it, expect, beforeEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import { useAuth } from '../../composables/useAuth';
import StaffPortal from '../StaffPortal.vue';
import App from '../../App.vue';
import { apiService } from '../../services/api';
import type { User } from '../../modules/identity/types/auth.types';

const librarianUser: User = {
  id: 3,
  name: 'Bibliotecario Sede Lima',
  short_name: 'Bibliotecario S.',
  initials: 'BS',
  email: 'librarian.lima@folium.org',
  role_id: 3,
  role: {
    id: 3,
    key: 'librarian',
    name: 'librarian',
    display_name: 'Bibliotecario de Sede',
    short_label: 'Bibliotecario',
    badge_variant: 'copper'
  },
  branch_id: 1
};

function makeRouter(initialPath = '/circulation') {
  const dummy = { template: '<div />' };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: dummy },
      { path: '/staff', component: dummy },
      { path: '/circulation', component: dummy },
      { path: '/catalog/manage', component: dummy },
      { path: '/transfers', component: dummy },
      { path: '/admin/branches', component: dummy },
      { path: '/admin/users', component: dummy },
      { path: '/403', component: dummy }
    ]
  });
  router.push(initialPath);
  return router;
}

describe('Circulation Loan Checkout Form (RF2.1 / RF7.1)', () => {
  beforeEach(() => {
    localStorage.clear();
    useAuth().logout();
    vi.restoreAllMocks();
  });

  it('validates barcode and positive integer user_id inline without native popups', async () => {
    useAuth().login(librarianUser, 'lib-token');
    const router = makeRouter('/circulation');
    await router.isReady();

    const wrapper = mount(StaffPortal, {
      props: { works: [], isLoading: false },
      global: { plugins: [router] }
    });

    const barcodeInput = wrapper.find('#loan-barcode');
    const userIdInput = wrapper.find('#loan-user-id');
    const submitBtn = wrapper.find('button[type="submit"]');

    expect(submitBtn.attributes('disabled')).toBeDefined();

    await barcodeInput.setValue('CAS-N1');
    await userIdInput.setValue('abc');
    expect(wrapper.find('#loan-user-id-error').text()).toContain('ID numérico entero positivo');
    expect(submitBtn.attributes('disabled')).toBeDefined();

    await userIdInput.setValue('0');
    expect(wrapper.find('#loan-user-id-error').exists()).toBe(true);
    expect(submitBtn.attributes('disabled')).toBeDefined();

    await userIdInput.setValue('6');
    expect(wrapper.find('#loan-user-id-error').exists()).toBe(false);
    expect(submitBtn.attributes('disabled')).toBeUndefined();
  });

  it('emits integer userId and only resets fields when onSuccess is invoked', async () => {
    useAuth().login(librarianUser, 'lib-token');
    const router = makeRouter('/circulation');
    await router.isReady();

    const wrapper = mount(StaffPortal, {
      props: { works: [], isLoading: false },
      global: { plugins: [router] }
    });

    await wrapper.find('#loan-barcode').setValue('  CAS-N1  ');
    await wrapper.find('#loan-user-id').setValue('6');
    await wrapper.find('form').trigger('submit');

    const emitted = wrapper.emitted('processLoan');
    expect(emitted).toBeTruthy();
    const payload = emitted![0][0] as {
      barcode: string;
      userId: number;
      onSuccess: () => void;
      onDone: () => void;
    };

    expect(payload.barcode).toBe('CAS-N1');
    expect(payload.userId).toBe(6);

    // On failure (only onDone called), inputs stay populated so staff can correct them
    payload.onDone();
    await flushPromises();
    expect((wrapper.find('#loan-barcode').element as HTMLInputElement).value).toBe('  CAS-N1  ');
    expect((wrapper.find('#loan-user-id').element as HTMLInputElement).value).toBe('6');

    // On success, inputs reset cleanly
    payload.onSuccess();
    await flushPromises();
    expect((wrapper.find('#loan-barcode').element as HTMLInputElement).value).toBe('');
    expect((wrapper.find('#loan-user-id').element as HTMLInputElement).value).toBe('');
  });

  it('App.vue sends { barcode, user_id } to POST /api/v1/loans and reloads catalog on success', async () => {
    useAuth().login(librarianUser, 'lib-token');
    const router = makeRouter('/circulation');
    await router.isReady();

    vi.spyOn(apiService, 'getWorks').mockResolvedValue({ status: 'success', data: [] });
    vi.spyOn(apiService, 'getBranches').mockResolvedValue({ status: 'success', data: [{ id: 1, name: 'Sede Lima' }] });
    const createLoanSpy = vi.spyOn(apiService, 'createLoan').mockResolvedValue({
      status: 'created',
      message: 'Préstamo registrado exitosamente',
      data: { id: 1, item_id: 3, barcode: 'CAS-N1', user_id: 6, due_date: '2026-12-19', item_status: 'loaned' }
    });

    const wrapper = mount(App, {
      global: { plugins: [router] }
    });
    await flushPromises();

    await wrapper.find('#loan-barcode').setValue('CAS-N1');
    await wrapper.find('#loan-user-id').setValue('6');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(createLoanSpy).toHaveBeenCalledTimes(1);
    expect(createLoanSpy).toHaveBeenCalledWith({
      barcode: 'CAS-N1',
      user_id: 6
    });
    expect((wrapper.find('#loan-barcode').element as HTMLInputElement).value).toBe('');
    expect((wrapper.find('#loan-user-id').element as HTMLInputElement).value).toBe('');
  });
});
