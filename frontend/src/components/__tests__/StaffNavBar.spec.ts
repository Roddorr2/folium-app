import { describe, it, expect, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { useAuth } from '../../composables/useAuth';
import StaffNavBar from '../StaffNavBar.vue';
import type { User, RoleKey } from '../../modules/identity/types/auth.types';

function makeUser(roleKey: RoleKey): User {
  return {
    id: 1,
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

describe('StaffNavBar Priority+ pattern', () => {
  beforeEach(() => {
    localStorage.clear();
    useAuth().logout();
  });

  it('renders 4 primary tabs and a "Más" dropdown for admin', async () => {
    useAuth().login(makeUser('admin'), 'admin-token');

    const wrapper = mount(StaffNavBar, {
      props: { activeModule: 'cataloging' }
    });

    expect(wrapper.find('button[aria-label="Módulo de Catalogación Bibliográfica"]').exists()).toBe(true);
    expect(wrapper.find('button[aria-label="Módulo de Circulación y Préstamos"]').exists()).toBe(true);
    expect(wrapper.find('button[aria-label="Módulo de Transferencias Interbibliotecarias ILL"]').exists()).toBe(true);
    expect(wrapper.find('button[aria-label="Módulo de Reservas y Cola"]').exists()).toBe(true);

    const moreTrigger = wrapper.find('button[aria-controls="staff-nav-more-menu"]');
    expect(moreTrigger.exists()).toBe(true);
    expect(moreTrigger.text()).toContain('Más');
    expect(moreTrigger.attributes('aria-expanded')).toBe('false');

    await moreTrigger.trigger('click');
    expect(moreTrigger.attributes('aria-expanded')).toBe('true');

    const menu = wrapper.find('#staff-nav-more-menu');
    const branchesItem = menu.find('button[aria-label="Gestión de Red de Sedes (Administrador)"]');
    expect(branchesItem.exists()).toBe(true);

    await branchesItem.trigger('click');
    expect(wrapper.emitted('select-module')?.[0]).toEqual(['branches']);
    expect(moreTrigger.attributes('aria-expanded')).toBe('false');
  });

  it('highlights the "Más" trigger with the active overflow label when branches or users is active', () => {
    useAuth().login(makeUser('admin'), 'admin-token');

    const wrapper = mount(StaffNavBar, {
      props: { activeModule: 'branches' }
    });

    const moreTrigger = wrapper.find('button[aria-controls="staff-nav-more-menu"]');
    expect(moreTrigger.text()).toContain('Sedes');
    expect(moreTrigger.text()).toContain('Red de Sedes');
    expect(moreTrigger.text()).not.toContain('Más');
    expect(moreTrigger.classes()).toContain('bg-[#2D5A3F]');
    expect(moreTrigger.attributes('aria-current')).toBe('page');
  });

  it('hides the "Más" dropdown for non-admin roles', () => {
    useAuth().login(makeUser('librarian'), 'lib-token');

    const wrapper = mount(StaffNavBar, {
      props: { activeModule: 'circulation' }
    });

    expect(wrapper.find('button[aria-controls="staff-nav-more-menu"]').exists()).toBe(false);
  });

  it('closes the dropdown on Escape', async () => {
    useAuth().login(makeUser('admin'), 'admin-token');

    const wrapper = mount(StaffNavBar, {
      props: { activeModule: 'cataloging' }
    });

    const moreTrigger = wrapper.find('button[aria-controls="staff-nav-more-menu"]');
    await moreTrigger.trigger('click');
    expect(moreTrigger.attributes('aria-expanded')).toBe('true');

    await moreTrigger.trigger('keydown', { key: 'Escape' });
    expect(moreTrigger.attributes('aria-expanded')).toBe('false');
  });
});
