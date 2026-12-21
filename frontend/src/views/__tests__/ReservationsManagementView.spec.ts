import { describe, it, expect, beforeEach, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { useAuth } from '../../composables/useAuth';
import ReservationsManagementView from '../ReservationsManagementView.vue';
import WemiWorkCard from '../../components/WemiWorkCard.vue';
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

const sampleReservations = [
  {
    id: 21,
    status: 'ready',
    queuePosition: null,
    work: { id: 104, title: 'La Casa de los Espíritus', dewey: '863.64 A43' },
    pickupBranch: { id: 3, name: 'Sede Cusco' },
    assignedItem: { id: 8, barcode: 'CASA-C1', shelfLocation: 'ESTANTE-C03' },
    borrower: { id: 6, name: 'Investigador Botánico Lector', email: 'reader@folium.org', dni: '00600700' },
    assignedAt: '2026-12-19T10:00:00+00:00',
    expiresAt: '2026-12-21T10:00:00+00:00',
    cancelledAt: null,
    reservedAt: '2026-12-17T10:00:00+00:00'
  },
  {
    id: 22,
    status: 'pending',
    queuePosition: 1,
    work: { id: 104, title: 'La Casa de los Espíritus', dewey: '863.64 A43' },
    pickupBranch: { id: 3, name: 'Sede Cusco' },
    assignedItem: null,
    borrower: { id: 3, name: 'Bibliotecario Sede Lima', email: 'librarian.lima@folium.org', dni: '00300400' },
    assignedAt: null,
    expiresAt: null,
    cancelledAt: null,
    reservedAt: '2026-12-18T10:00:00+00:00'
  }
];

describe('Reservations FIFO Queue & WemiWorkCard (RF2.4 / US3-02 / RF7.4)', () => {
  beforeEach(() => {
    localStorage.clear();
    useAuth().logout();
    vi.restoreAllMocks();
  });

  it('lists staff reservations queue and cancels an active reservation via ConfirmModal', async () => {
    useAuth().login(cuscoLibrarian, 'cusco-token');

    const getSpy = vi.spyOn(apiService, 'getReservations').mockResolvedValue({
      status: 'success',
      data: sampleReservations
    });
    const cancelSpy = vi.spyOn(apiService, 'cancelReservation').mockResolvedValue({
      status: 'cancelled',
      message: 'Reserva cancelada.',
      data: { ...sampleReservations[0], status: 'cancelled' }
    });

    const wrapper = mount(ReservationsManagementView, {
      global: { stubs: { Teleport: true } }
    });
    await flushPromises();

    expect(getSpy).toHaveBeenCalledWith({ status: 'active', scope: 'staff' });
    expect(wrapper.text()).toContain('La Casa de los Espíritus');
    expect(wrapper.text()).toContain('CASA-C1');
    expect(wrapper.text()).toContain('Turno #1');
    expect(wrapper.text()).toContain('00600700');

    const cancelButtons = wrapper.findAll('button').filter(b => b.text().includes('Cancelar Reserva'));
    expect(cancelButtons).toHaveLength(2);

    await cancelButtons[0].trigger('click');
    await flushPromises();

    const confirmBtn = wrapper.findAll('button').find(b => b.text().includes('Confirmar Cancelación'));
    expect(confirmBtn).toBeDefined();
    await confirmBtn!.trigger('click');
    await flushPromises();

    expect(cancelSpy).toHaveBeenCalledTimes(1);
    expect(cancelSpy).toHaveBeenCalledWith(21);
    expect(wrapper.emitted('reservation-updated')).toBeTruthy();
  });

  it('emits real reserve-work and cancel-reservation events from zero-stock WemiWorkCard instead of fake local toggle', async () => {
    const zeroStockWork = {
      id: 104,
      title: 'La Casa de los Espíritus',
      author: 'Isabel Allende',
      dewey: '863.64 A43',
      nature: 'Novela',
      subjects: ['Realismo Mágico'],
      availableCount: 0,
      branchAvailability: []
    };

    const unreservedWrapper = mount(WemiWorkCard, {
      props: {
        work: zeroStockWork,
        branches: [{ id: 1, name: 'Sede Lima Central' }],
        currentBranchId: 1,
        userReservation: null
      }
    });

    const reserveBtn = unreservedWrapper.findAll('button').find(b => b.text().includes('Reservar Turno'));
    expect(reserveBtn).toBeDefined();
    await reserveBtn!.trigger('click');
    expect(unreservedWrapper.emitted('reserve-work')?.[0]).toEqual([zeroStockWork]);

    const reservedWrapper = mount(WemiWorkCard, {
      props: {
        work: zeroStockWork,
        branches: [{ id: 1, name: 'Sede Lima Central' }],
        currentBranchId: 1,
        userReservation: sampleReservations[1]
      }
    });

    const cancelBtn = reservedWrapper.findAll('button').find(b => b.text().includes('En Cola (Turno #1) · Cancelar'));
    expect(cancelBtn).toBeDefined();
    await cancelBtn!.trigger('click');
    expect(reservedWrapper.emitted('cancel-reservation')?.[0]).toEqual([sampleReservations[1]]);
  });
});
