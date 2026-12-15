import { describe, it, expect, beforeEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { useAuth } from '../../composables/useAuth';
import TransfersManagementView from '../TransfersManagementView.vue';
import { apiService } from '../../services/api';
import type { User } from '../../modules/identity/types/auth.types';

const cuscoLibrarian: User = {
  id: 4,
  name: 'Bibliotecaria Sede Cusco',
  short_name: 'Bibliotecaria S.',
  initials: 'BS',
  email: 'librarian.cusco@folium.org',
  role_id: 3,
  role: {
    id: 3,
    key: 'librarian',
    name: 'librarian',
    display_name: 'Bibliotecario de Sede',
    short_label: 'Bibliotecario',
    badge_variant: 'copper'
  },
  branch_id: 3
};

const sampleTransfers = [
  {
    id: 11,
    item_id: 3,
    barcode: 'CAS-N1',
    work_title: 'Cien Años de Soledad',
    shelf_location: 'ESTANTE-A04',
    origin_branch_id: 1,
    origin_branch_name: 'Sede Lima Central',
    destination_branch_id: 3,
    destination_branch_name: 'Sede Cusco',
    status: 'in_transit',
    reason: 'ill_request'
  },
  {
    id: 12,
    item_id: 5,
    barcode: 'RAY-N1',
    work_title: 'Rayuela',
    shelf_location: 'ESTANTE-A05',
    origin_branch_id: 3,
    origin_branch_name: 'Sede Cusco',
    destination_branch_id: 1,
    destination_branch_name: 'Sede Lima Central',
    status: 'in_transit',
    reason: 'repatriation'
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
      data: { ...sampleTransfers[0], status: 'completed', item_status: 'available' }
    });

    const wrapper = mount(TransfersManagementView);
    await flushPromises();

    expect(getSpy).toHaveBeenCalledWith({ status: 'in_transit' });
    expect(wrapper.text()).toContain('CAS-N1');
    expect(wrapper.text()).toContain('RAY-N1');

    // Only transfer #11 (destination_branch_id === 3) gets the Confirmar Recepción button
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
