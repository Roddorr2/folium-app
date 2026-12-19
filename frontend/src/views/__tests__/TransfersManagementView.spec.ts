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

    const shelfInput = wrapper.find('input[aria-label="Nueva ubicación en estante para transferencia 11"]');
    await shelfInput.setValue('ESTANTE-C88');
    await confirmButtons[0].trigger('click');
    await flushPromises();

    expect(receiveSpy).toHaveBeenCalledTimes(1);
    expect(receiveSpy).toHaveBeenCalledWith(11, { shelf_location: 'ESTANTE-C88' });
    expect(wrapper.emitted('transfer-received')).toBeTruthy();
  });
});
