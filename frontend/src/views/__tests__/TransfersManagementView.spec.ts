import { describe, it, expect, beforeEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { useAuth } from '../../composables/useAuth';
import TransfersManagementView from '../TransfersManagementView.vue';
import { apiService } from '../../services/api';
import type { User } from '../../modules/identity/types/auth.types';

const cuscoLibrarian: User = {
  id: 4,
  name: 'Bibliotecaria Sede Cusco',
  shortName: 'Bibliotecaria S.',
  initials: 'BS',
  email: 'librarian.cusco@folium.org',
  role: {
    id: 3,
    key: 'librarian',
    displayName: 'Bibliotecario de Sede',
    shortLabel: 'Bibliotecario',
    badgeVariant: 'copper'
  },
  branch: { id: 3, name: 'Sede Cusco' }
};

const networkLibrarian: User = {
  id: 2,
  name: 'Coordinador de Red',
  shortName: 'Coordinador d.',
  initials: 'CR',
  email: 'network.librarian@folium.org',
  role: {
    id: 4,
    key: 'network_librarian',
    displayName: 'Bibliotecario de Red',
    shortLabel: 'Bib. de Red',
    badgeVariant: 'crimson'
  },
  branch: null
};

const sampleTransfers = [
  {
    id: 11,
    itemId: 3,
    barcode: 'CAS-N1',
    workTitle: 'Cien Años de Soledad',
    shelfLocation: 'ESTANTE-A04',
    originBranch: { id: 1, name: 'Sede Lima Central' },
    destinationBranch: { id: 3, name: 'Sede Cusco' },
    status: 'in_transit',
    reason: 'ill_request',
    resolvedAt: null
  },
  {
    id: 12,
    itemId: 5,
    barcode: 'RAY-N1',
    workTitle: 'Rayuela',
    shelfLocation: 'ESTANTE-A05',
    originBranch: { id: 3, name: 'Sede Cusco' },
    destinationBranch: { id: 1, name: 'Sede Lima Central' },
    status: 'in_transit',
    reason: 'repatriation',
    resolvedAt: null
  }
];

describe('TransfersManagementView (RF5.2 / RF5.3 / ILL-01)', () => {
  beforeEach(() => {
    localStorage.clear();
    useAuth().logout();
    vi.restoreAllMocks();
  });

  it('shows Confirmar Recepción only for transfers destined to the local librarian branch and sends optional shelf_location', async () => {
    useAuth().login(cuscoLibrarian, 'cusco-token');

    const getSpy = vi.spyOn(apiService, 'getTransfers').mockResolvedValue({
      status: 'success',
      data: sampleTransfers
    });
    const receiveSpy = vi.spyOn(apiService, 'receiveTransfer').mockResolvedValue({
      status: 'completed',
      message: 'Ejemplar recibido.',
      data: { ...sampleTransfers[0], status: 'completed', itemStatus: 'available' }
    });

    const wrapper = mount(TransfersManagementView);
    await flushPromises();

    expect(getSpy).toHaveBeenCalledWith({ status: 'in_transit' });
    expect(wrapper.text()).toContain('CAS-N1');
    expect(wrapper.text()).toContain('RAY-N1');

    // Only transfer #11 (destinationBranch.id === 3) gets the Confirmar Recepción button
    const confirmButtons = wrapper.findAll('button').filter(b => b.text().includes('Confirmar Recepción'));
    expect(confirmButtons).toHaveLength(1);
    expect(wrapper.text()).toContain('Esperando recepción en Sede Lima Central');

    // Local librarian must NOT see Declarar Extravío button (RF5.6 RBAC)
    const lostButtons = wrapper.findAll('button').filter(b => b.text().includes('Declarar Extravío'));
    expect(lostButtons).toHaveLength(0);

    const shelfInput = wrapper.find('input[aria-label="Nueva ubicación en estante para transferencia 11"]');
    await shelfInput.setValue('ESTANTE-C88');
    await confirmButtons[0].trigger('click');
    await flushPromises();

    expect(receiveSpy).toHaveBeenCalledTimes(1);
    expect(receiveSpy).toHaveBeenCalledWith(11, { shelf_location: 'ESTANTE-C88' });
    expect(wrapper.emitted('transfer-received')).toBeTruthy();
  });

  it('allows network librarian to declare a transfer lost with inline reason validation (RF5.6 / US4-04 / ILL-02)', async () => {
    useAuth().login(networkLibrarian, 'net-token');

    vi.spyOn(apiService, 'getTransfers').mockResolvedValue({
      status: 'success',
      data: sampleTransfers
    });
    const markLostSpy = vi.spyOn(apiService, 'markTransferLost').mockResolvedValue({
      status: 'failed',
      message: 'Incidencia procesada.',
      data: { ...sampleTransfers[0], status: 'failed', itemStatus: 'lost' }
    });

    const wrapper = mount(TransfersManagementView, {
      global: {
        stubs: {
          Teleport: true
        }
      }
    });
    await flushPromises();

    const lostButtons = wrapper.findAll('button').filter(b => b.text().includes('Declarar Extravío'));
    expect(lostButtons).toHaveLength(2);

    // Open incident confirmation modal for transfer #11
    await lostButtons[0].trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('Declarar Extravío en Tránsito');

    // Trying to submit without a valid reason shows inline error and blocks API call
    const confirmLostBtn = wrapper.findAll('button').find(b => b.text().includes('Confirmar Extravío'));
    expect(confirmLostBtn).toBeDefined();
    await confirmLostBtn!.trigger('click');
    await flushPromises();

    expect(markLostSpy).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain('Debes indicar el motivo de la incidencia');

    // Enter valid reason and confirm
    const reasonInput = wrapper.find('#incident-reason-input');
    await reasonInput.setValue('Ejemplar sin registro de llegada tras 15 días en valija intersede.');
    await confirmLostBtn!.trigger('click');
    await flushPromises();

    expect(markLostSpy).toHaveBeenCalledTimes(1);
    expect(markLostSpy).toHaveBeenCalledWith(11, {
      reason: 'Ejemplar sin registro de llegada tras 15 días en valija intersede.'
    });
    expect(wrapper.emitted('transfer-received')).toBeTruthy();
  });
});
