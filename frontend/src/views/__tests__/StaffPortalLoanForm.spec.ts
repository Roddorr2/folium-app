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

  it('validates barcode and borrower DNI or email inline without native popups', async () => {
    useAuth().login(librarianUser, 'lib-token');
    const router = makeRouter('/circulation');
    await router.isReady();

    const wrapper = mount(StaffPortal, {
      props: { works: [], isLoading: false },
      global: { plugins: [router] }
    });

    const barcodeInput = wrapper.find('#loan-barcode');
    const identifierInput = wrapper.find('#loan-borrower-identifier');
    const submitBtn = wrapper.find('button[type="submit"]');

    expect(submitBtn.attributes('disabled')).toBeDefined();

    await barcodeInput.setValue('CAS-N1');

    // Too short DNI -> rejected
    await identifierInput.setValue('6');
    expect(wrapper.find('#loan-borrower-identifier-error').text()).toContain('DNI válido');
    expect(submitBtn.attributes('disabled')).toBeDefined();

    // Malformed email -> rejected
    await identifierInput.setValue('reader@invalid');
    expect(wrapper.find('#loan-borrower-identifier-error').text()).toContain('correo electrónico válido');
    expect(submitBtn.attributes('disabled')).toBeDefined();

    // Valid DNI -> accepted
    await identifierInput.setValue('00600700');
    expect(wrapper.find('#loan-borrower-identifier-error').exists()).toBe(false);
    expect(submitBtn.attributes('disabled')).toBeUndefined();

    // Valid email -> accepted
    await identifierInput.setValue('reader@folium.org');
    expect(wrapper.find('#loan-borrower-identifier-error').exists()).toBe(false);
    expect(submitBtn.attributes('disabled')).toBeUndefined();
  });

  it('emits trimmed borrowerIdentifier and only resets fields when onSuccess is invoked', async () => {
    useAuth().login(librarianUser, 'lib-token');
    const router = makeRouter('/circulation');
    await router.isReady();

    const wrapper = mount(StaffPortal, {
      props: { works: [], isLoading: false },
      global: { plugins: [router] }
    });

    await wrapper.find('#loan-barcode').setValue('  CAS-N1  ');
    await wrapper.find('#loan-borrower-identifier').setValue('  00600700  ');
    await wrapper.find('form').trigger('submit');

    const emitted = wrapper.emitted('processLoan');
    expect(emitted).toBeTruthy();
    const payload = emitted![0][0] as {
      barcode: string;
      borrowerIdentifier: string;
      onSuccess: () => void;
      onDone: () => void;
    };

    expect(payload.barcode).toBe('CAS-N1');
    expect(payload.borrowerIdentifier).toBe('00600700');

    // On failure (only onDone called), inputs stay populated so staff can correct them
    payload.onDone();
    await flushPromises();
    expect((wrapper.find('#loan-barcode').element as HTMLInputElement).value).toBe('  CAS-N1  ');
    expect((wrapper.find('#loan-borrower-identifier').element as HTMLInputElement).value).toBe('  00600700  ');

    // On success, inputs reset cleanly
    payload.onSuccess();
    await flushPromises();
    expect((wrapper.find('#loan-barcode').element as HTMLInputElement).value).toBe('');
    expect((wrapper.find('#loan-borrower-identifier').element as HTMLInputElement).value).toBe('');
  });

  it('App.vue sends { barcode, borrower_identifier } to POST /api/v1/loans and reloads catalog on success', async () => {
    useAuth().login(librarianUser, 'lib-token');
    const router = makeRouter('/circulation');
    await router.isReady();

    vi.spyOn(apiService, 'getWorks').mockResolvedValue({ status: 'success', data: [] });
    vi.spyOn(apiService, 'getBranches').mockResolvedValue({ status: 'success', data: [{ id: 1, name: 'Sede Lima' }] });
    const createLoanSpy = vi.spyOn(apiService, 'createLoan').mockResolvedValue({
      status: 'created',
      message: 'Préstamo registrado exitosamente',
      data: {
        id: 1,
        item_id: 3,
        barcode: 'CAS-N1',
        user_id: 6,
        borrower: {
          id: 6,
          name: 'Investigador Botánico Lector',
          email: 'reader@folium.org',
          dni: '00600700'
        },
        due_date: '2026-12-19',
        item_status: 'loaned'
      }
    });

    const wrapper = mount(App, {
      global: { plugins: [router] }
    });
    await flushPromises();

    await wrapper.find('#loan-barcode').setValue('CAS-N1');
    await wrapper.find('#loan-borrower-identifier').setValue('reader@folium.org');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(createLoanSpy).toHaveBeenCalledTimes(1);
    expect(createLoanSpy).toHaveBeenCalledWith({
      barcode: 'CAS-N1',
      borrower_identifier: 'reader@folium.org'
    });
    expect((wrapper.find('#loan-barcode').element as HTMLInputElement).value).toBe('');
    expect((wrapper.find('#loan-borrower-identifier').element as HTMLInputElement).value).toBe('');
  });

  it('App.vue sends { barcode } to POST /api/v1/loans/return and clears input only on success', async () => {
    useAuth().login(librarianUser, 'lib-token');
    const router = makeRouter('/circulation');
    await router.isReady();

    vi.spyOn(apiService, 'getWorks').mockResolvedValue({ status: 'success', data: [] });
    vi.spyOn(apiService, 'getBranches').mockResolvedValue({ status: 'success', data: [{ id: 1, name: 'Sede Lima' }] });
    const returnLoanSpy = vi.spyOn(apiService, 'returnLoan').mockResolvedValue({
      status: 'returned',
      message: 'Devolución registrada.',
      data: {
        loan_id: 1,
        item_id: 3,
        barcode: 'CAS-N1',
        item_status: 'in_transit',
        repatriation_required: true,
        overdue_days: 0,
        suspension_applied: false
      }
    });

    const wrapper = mount(App, {
      global: { plugins: [router] }
    });
    await flushPromises();

    const forms = wrapper.findAll('form');
    const returnForm = forms[1];
    await wrapper.find('#return-barcode').setValue('  CAS-N1  ');
    await returnForm.trigger('submit');
    await flushPromises();

    expect(returnLoanSpy).toHaveBeenCalledTimes(1);
    expect(returnLoanSpy).toHaveBeenCalledWith({ barcode: 'CAS-N1' });
    expect((wrapper.find('#return-barcode').element as HTMLInputElement).value).toBe('');
  });
});
