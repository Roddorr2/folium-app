import { describe, it, expect, beforeEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import App from '../App.vue';
import { apiService } from '../services/api';
import { useAuth } from '../composables/useAuth';
import type { User, RoleKey } from '../modules/identity/types/auth.types';

function makeUser(roleKey: RoleKey): User {
  return {
    id: roleKey === 'admin' ? 1 : 5,
    name: `User ${roleKey}`,
    shortName: `User ${roleKey}`,
    initials: 'UR',
    email: `${roleKey}@folium.org`,
    dni: '71234567',
    role: {
      id: roleKey === 'admin' ? 1 : 2,
      key: roleKey,
      displayName: roleKey,
      shortLabel: roleKey,
      badgeVariant: 'forest'
    },
    branch: { id: 1, name: 'Sede Lima Central' }
  };
}

function makeRouter(initialPath = '/') {
  const dummy = { template: '<div />' };
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: dummy },
      { path: '/staff', component: dummy },
      { path: '/circulation', component: dummy },
      { path: '/catalog/manage', component: dummy },
      { path: '/transfers', component: dummy },
      { path: '/reservations', component: dummy },
      { path: '/admin/branches', component: dummy },
      { path: '/admin/users', component: dummy },
      { path: '/403', component: dummy }
    ]
  });
  void router.push(initialPath);
  return router;
}

const sampleWork = {
  id: 1,
  title: 'Rayuela',
  authors: [{ id: 1, name: 'Julio Cortázar' }],
  subjects: [{ id: 1, name: 'Literatura' }],
  abstract: 'Novela emblemática.',
  availableCount: 1,
  totalItemsCount: 1,
  manifestationsCount: 1,
  branchAvailability: [{ branchId: 1, branchName: 'Sede Lima Central', availableCount: 1 }]
};

describe('App.vue navigation, auth, and data flows', () => {
  beforeEach(() => {
    localStorage.clear();
    useAuth().logout();
    vi.restoreAllMocks();
    vi.spyOn(apiService, 'getWorks').mockResolvedValue({
      status: 'success',
      data: [sampleWork],
      meta: { activeInTransitCount: 0 }
    });
    vi.spyOn(apiService, 'getBranches').mockResolvedValue({
      status: 'success',
      data: [{ id: 1, name: 'Sede Lima Central' }]
    });
    vi.spyOn(apiService, 'getReservations').mockResolvedValue({
      status: 'success',
      data: []
    });
    vi.spyOn(apiService, 'getNotifications').mockResolvedValue({
      status: 'success',
      data: [],
      unreadCount: 0
    });
  });

  const mountApp = async (initialPath = '/') => {
    const router = makeRouter(initialPath);
    await router.isReady();
    const wrapper = mount(App, {
      global: {
        plugins: [router],
        stubs: {
          CatalogHeader: { template: '<div data-test="header" />' },
          ReaderPortal: { template: '<div data-test="reader-portal" />' },
          StaffPortal: { template: '<div data-test="staff-portal" />' },
          Forbidden403: { template: '<div data-test="forbidden" />' },
          LoginModal: { template: '<div data-test="login-modal" />' },
          WemiWorkDetailModal: { template: '<div data-test="detail-modal" />' },
          IllTransferModal: { template: '<div data-test="ill-modal" />' },
          NewWorkModal: { template: '<div data-test="new-work-modal" />' },
          EditWorkModal: { template: '<div data-test="edit-work-modal" />' },
          WorkWemiManagerModal: { template: '<div data-test="wemi-modal" />' },
          PaperToast: { template: '<div data-test="toast" />' }
        }
      }
    });
    await flushPromises();
    return { wrapper, router };
  };

  it('loads works on mount and handles unauthenticated/reader/staff navigation', async () => {
    const { wrapper, router } = await mountApp('/');
    expect(apiService.getWorks).toHaveBeenCalledTimes(1);
    expect(wrapper.find('[data-test="reader-portal"]').exists()).toBe(true);

    const header = wrapper.findComponent({ name: 'CatalogHeader' });
    // Unauthenticated navigation to staff opens login modal
    await wrapper.find('[data-test="header"]').exists();
    void header;

    // Trigger exposed script handlers via vm
    const vm = wrapper.vm as unknown as Record<string, (...args: unknown[]) => unknown>;
    vm.handleNavigate('staff');
    await flushPromises();
    expect(vm.isLoginModalOpen).toBe(true);

    // Reader login redirects to '/'
    await vm.handleLoginSuccess({ status: 'success', token: 'r-tok', user: makeUser('reader') });
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/');
    expect(wrapper.find('[data-test="reader-portal"]').exists()).toBe(true);

    // Reader attempting staff portal is denied and returned to '/'
    vm.handleNavigate('staff');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/');

    // Staff login redirects to '/staff'
    await vm.handleLoginSuccess({ status: 'success', token: 'a-tok', user: makeUser('admin') });
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/staff');
    expect(wrapper.find('[data-test="staff-portal"]').exists()).toBe(true);

    // Staff navigating back to reader goes to '/'
    vm.handleNavigate('reader');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/');

    // Logout clears session and routes to '/'
    vi.spyOn(apiService, 'logout').mockResolvedValue({ status: 'success' });
    await vm.handleLogout();
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/');
    expect(useAuth().currentUser.value).toBeNull();
  });

  it('routes staff users to circulation on borrow action and reloads on status change', async () => {
    useAuth().login(makeUser('librarian'), 'lib-tok');
    const { wrapper, router } = await mountApp('/');
    const vm = wrapper.vm as unknown as Record<string, (...args: unknown[]) => unknown>;

    vm.handleBorrowItemFromModal({ item: { barcode: 'BC-101' } });
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/circulation');

    const beforeCalls = vi.mocked(apiService.getWorks).mock.calls.length;
    vm.selectedStatus = 'Disponible';
    await flushPromises();
    expect(vi.mocked(apiService.getWorks).mock.calls.length).toBeGreaterThan(beforeCalls);
  });
});
