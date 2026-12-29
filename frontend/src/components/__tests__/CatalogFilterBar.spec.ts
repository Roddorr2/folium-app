import { describe, it, expect, beforeEach, afterEach } from 'vitest';
import { mount } from '@vue/test-utils';
import CatalogFilterBar from '../CatalogFilterBar.vue';

const baseProps = {
  searchQuery: '',
  selectedBranch: 'all',
  selectedStatus: 'all',
  branches: [{ id: 1, name: 'Sede Lima Central' }],
  subjects: ['Botánica Neotropical', 'Realismo Mágico'],
  activeSubjects: [],
  totalCount: 12,
  filteredCount: 12,
  hasActiveFilters: false
};

describe('CatalogFilterBar', () => {
  const originalPlatform = Object.getOwnPropertyDescriptor(Navigator.prototype, 'platform');
  const originalUserAgentData = Object.getOwnPropertyDescriptor(Navigator.prototype, 'userAgentData');

  const setPlatform = (platform: string) => {
    Object.defineProperty(Navigator.prototype, 'userAgentData', {
      configurable: true,
      get: () => ({ platform })
    });
    Object.defineProperty(Navigator.prototype, 'platform', {
      configurable: true,
      get: () => platform
    });
  };

  beforeEach(() => {
    setPlatform('Win32');
  });

  afterEach(() => {
    if (originalPlatform) {
      Object.defineProperty(Navigator.prototype, 'platform', originalPlatform);
    }
    if (originalUserAgentData) {
      Object.defineProperty(Navigator.prototype, 'userAgentData', originalUserAgentData);
    } else {
      delete (Navigator.prototype as Record<string, unknown>).userAgentData;
    }
  });

  it('shows Ctrl K on Windows and focuses the search input on Ctrl+K', async () => {
    setPlatform('Windows');
    const wrapper = mount(CatalogFilterBar, {
      props: baseProps,
      attachTo: document.body
    });

    const kbd = wrapper.find('kbd');
    expect(kbd.exists()).toBe(true);
    expect(kbd.text()).toBe('Ctrl K');

    const input = wrapper.find('#catalog-search-input').element as HTMLInputElement;
    expect(document.activeElement).not.toBe(input);

    const event = new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, cancelable: true });
    window.dispatchEvent(event);

    expect(event.defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(input);

    wrapper.unmount();
  });

  it('shows ⌘K on macOS and focuses the search input on Meta+K', async () => {
    setPlatform('macOS');
    const wrapper = mount(CatalogFilterBar, {
      props: baseProps,
      attachTo: document.body
    });

    const kbd = wrapper.find('kbd');
    expect(kbd.exists()).toBe(true);
    expect(kbd.text()).toBe('⌘K');

    const input = wrapper.find('#catalog-search-input').element as HTMLInputElement;
    const event = new KeyboardEvent('keydown', { key: 'k', metaKey: true, cancelable: true });
    window.dispatchEvent(event);

    expect(event.defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(input);

    wrapper.unmount();
  });

  it('clears the search query on Escape when text is present', async () => {
    const wrapper = mount(CatalogFilterBar, {
      props: { ...baseProps, searchQuery: 'Inca' }
    });

    expect(wrapper.find('kbd').exists()).toBe(false);

    await wrapper.find('#catalog-search-input').trigger('keydown', { key: 'Escape' });
    expect(wrapper.emitted('update:searchQuery')?.[0]).toEqual(['']);
  });

  it('renders subject filter chips as buttons and emits toggle-subject on click', async () => {
    const wrapper = mount(CatalogFilterBar, { props: baseProps });

    const chip = wrapper.find('button[aria-label="Filtrar por materia Realismo Mágico"]');
    expect(chip.exists()).toBe(true);

    await chip.trigger('click');
    expect(wrapper.emitted('toggle-subject')?.[0]).toEqual(['Realismo Mágico']);
  });
});
