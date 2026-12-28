import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import WemiWorkCard from '../WemiWorkCard.vue';
import ReaderPortal from '../../views/ReaderPortal.vue';

const BRANCHES = [
  { id: 1, name: 'Sede Lima Central', city: 'Lima' },
  { id: 2, name: 'Sede Arequipa', city: 'Arequipa' },
  { id: 3, name: 'Sede Cusco', city: 'Cusco' }
];

describe('OPAC-01 & SRCH-01 UI (RF4.1, RF5.1, RF7.2, RF7.4)', () => {
  it('renders distributed branch availability accurately and avoids raw ID fallbacks', () => {
    const work = {
      id: 42,
      title: '1984',
      author: 'George Orwell',
      dewey: null,
      nature: 'Novela',
      subjects: ['Distopía'],
      availableCount: 3,
      totalItemsCount: 6,
      manifestationsCount: 1,
      branchAvailability: [
        { branchId: 1, branchName: 'Sede Lima Central', availableCount: 2 },
        { branchId: 3, branchName: 'Sede Cusco', availableCount: 1 }
      ]
    };

    const wrapper = mount(WemiWorkCard, {
      props: {
        work,
        branches: BRANCHES,
        currentBranchId: 1
      }
    });

    const text = wrapper.text();
    expect(text).toContain('Sedes con stock disponible:');
    expect(text).toContain('Lima Central (2)');
    expect(text).toContain('Cusco (1)');
    expect(text).not.toContain('Arequipa (0)');
    expect(text).toContain('Sin clasificación CDD');
    expect(text).not.toContain('CDD #42');
    expect(text).toContain('Préstamo inmediato');
  });

  it('suppresses zero-count branch pills and shows consolidated empty state when unavailable (RF7.4)', async () => {
    const work = {
      id: 77,
      title: 'Sapiens',
      author: 'Yuval Noah Harari',
      dewey: '909',
      nature: 'Ensayo',
      subjects: ['Historia'],
      availableCount: 0,
      totalItemsCount: 3,
      manifestationsCount: 1,
      branchAvailability: []
    };

    const wrapper = mount(WemiWorkCard, {
      props: {
        work,
        branches: BRANCHES,
        currentBranchId: 1
      }
    });

    const text = wrapper.text();
    expect(text).toContain('Sin ejemplares físicos disponibles actualmente en red');
    expect(text).not.toContain('Sedes con stock disponible:');
    expect(text).not.toContain('(0)');

    const illButton = wrapper.find('button[aria-label*="préstamo intersede"]');
    expect(illButton.attributes('disabled')).toBeDefined();

    const reserveBtn = wrapper.find('button[aria-label*="Reservar turno"]');
    expect(reserveBtn.exists()).toBe(true);
    await reserveBtn.trigger('click');
    expect(wrapper.emitted('reserve-work')).toBeTruthy();
  });

  it('preserves server-side typo-tolerant search hits in ReaderPortal when serverSearchActive is true (RF4.1)', () => {
    const work = {
      id: 10,
      title: 'Cien Años de Soledad',
      author: 'Gabriel García Márquez',
      dewey: '863',
      nature: 'Obra Literaria',
      subjects: ['Realismo Mágico'],
      availableCount: 2,
      totalItemsCount: 2,
      manifestationsCount: 1,
      branchAvailability: [
        { branchId: 1, branchName: 'Sede Lima Central', availableCount: 2 }
      ]
    };

    const wrapper = mount(ReaderPortal, {
      props: {
        works: [work],
        branches: BRANCHES,
        currentBranchId: 1,
        searchQuery: 'Soledd',
        serverSearchActive: true,
        selectedBranch: 'all',
        selectedStatus: 'all',
        activeSubjects: [],
        isLoading: false
      }
    });

    expect(wrapper.text()).toContain('Cien Años de Soledad');
    expect(wrapper.text()).not.toContain('No se encontraron registros');
  });
});
