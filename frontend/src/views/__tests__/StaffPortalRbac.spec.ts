import { describe, it, expect, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import { useAuth } from '../../composables/useAuth';
import CatalogHeader from '../../components/CatalogHeader.vue';
import StaffPortal from '../StaffPortal.vue';
import type { User, RoleKey } from '../../modules/identity/types/auth.types';

function makeUser(roleKey: RoleKey): User {
  return {
    id: 10,
    name: `Usuario ${roleKey}`,
    shortName: `Usuario ${roleKey}`,
    initials: 'US',
    email: `${roleKey}@folium.org`,
    role: {
      id: 1,
      key: roleKey,
      displayName: roleKey,
      shortLabel: roleKey,
      badgeVariant: 'forest'
    },
    branch: { id: 1, name: 'Sede Lima' }
  };
}

function makeTestRouter(initialPath = '/catalog/manage') {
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

const sampleWorks = [
  { id: 101, title: 'Cien Años de Soledad', author: 'Gabriel García Márquez', availableCount: 3 }
];

describe('RBAC Enforcement for Reader vs Staff Works CRUD', () => {
  beforeEach(() => {
    localStorage.clear();
    useAuth().logout();
  });

  it('hides the Personal portal toggle in CatalogHeader for a logged-in reader', () => {
    const reader = makeUser('reader');
    useAuth().login(reader, 'reader-token');

    const wrapper = mount(CatalogHeader, {
      props: {
        branches: [{ id: 1, name: 'Sede Lima' }],
        currentBranchId: 1,
        activePortal: 'reader',
        currentUser: reader,
        canAccessStaff: false
      }
    });

    expect(wrapper.find('button[aria-label="Portal de Empleados"]').exists()).toBe(false);
    expect(wrapper.text()).toContain('Salir');
  });

  it('blocks a logged-in reader from viewing or using Works CRUD in StaffPortal', async () => {
    useAuth().login(makeUser('reader'), 'reader-token');
    const router = makeTestRouter('/catalog/manage');
    await router.isReady();

    const wrapper = mount(StaffPortal, {
      props: { works: sampleWorks, isLoading: false },
      global: { plugins: [router] }
    });

    expect(wrapper.text()).not.toContain('Registrar Nueva Obra');
    expect(wrapper.find('button[aria-label^="Editar obra"]').exists()).toBe(false);
    expect(wrapper.find('button[aria-label^="Eliminar obra"]').exists()).toBe(false);
    expect(wrapper.find('button[aria-label="Módulo de Catalogación Bibliográfica"]').exists()).toBe(false);
    expect(wrapper.text()).toContain('CÓDIGO 403 · ACCESO DENEGADO');
  });

  it('blocks a local librarian from Works CRUD while allowing Circulation', async () => {
    useAuth().login(makeUser('librarian'), 'lib-token');
    const router = makeTestRouter('/staff');
    await router.isReady();

    const wrapper = mount(StaffPortal, {
      props: { works: sampleWorks, isLoading: false },
      global: { plugins: [router] }
    });

    expect(wrapper.find('button[aria-label="Módulo de Catalogación Bibliográfica"]').exists()).toBe(false);
    expect(wrapper.find('button[aria-label="Módulo de Circulación y Préstamos"]').exists()).toBe(true);
    expect(wrapper.text()).toContain('Registrar Préstamo Físico');
    expect(wrapper.text()).not.toContain('Registrar Nueva Obra');
  });

  it('allows a cataloger to manage Works CRUD while hiding Circulation and Admin tabs', async () => {
    useAuth().login(makeUser('cataloger'), 'cat-token');
    const router = makeTestRouter('/catalog/manage');
    await router.isReady();

    const wrapper = mount(StaffPortal, {
      props: { works: sampleWorks, isLoading: false },
      global: { plugins: [router] }
    });

    expect(wrapper.find('button[aria-label="Módulo de Catalogación Bibliográfica"]').exists()).toBe(true);
    expect(wrapper.find('button[aria-label="Módulo de Circulación y Préstamos"]').exists()).toBe(false);
    expect(wrapper.find('button[aria-label="Gestión de Usuarios y Roles (Administrador)"]').exists()).toBe(false);
    expect(wrapper.text()).toContain('Registrar Nueva Obra');
    expect(wrapper.find('button[aria-label^="Editar obra"]').exists()).toBe(true);
    expect(wrapper.find('button[aria-label^="Eliminar obra"]').exists()).toBe(true);
  });

  it('navigates across staff modules when an admin clicks module tabs', async () => {
    useAuth().login(makeUser('admin'), 'admin-token');
    const router = makeTestRouter('/staff');
    await router.isReady();

    const wrapper = mount(StaffPortal, {
      props: { works: sampleWorks, isLoading: false },
      global: { plugins: [router] }
    });

    const vm = wrapper.vm as unknown as Record<string, (...args: unknown[]) => unknown>;
    vm.handleSelectModule('branches');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/admin/branches');

    vm.handleSelectModule('users');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/admin/users');

    vm.handleSelectModule('transfers');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/transfers');

    vm.handleSelectModule('cataloging');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/catalog/manage');

    vm.handleSelectModule('circulation');
    await flushPromises();
    expect(router.currentRoute.value.path).toBe('/circulation');
  });
});
