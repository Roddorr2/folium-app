import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import BranchesManagementView from '../BranchesManagementView.vue';
import NewWorkModal from '../../components/NewWorkModal.vue';
import { apiService } from '../../services/api';

const sampleBranches = [
  { id: 1, name: 'Sede Lima Central', city: 'Lima', address: 'Av. Abancay 102', phone: '(01) 512-8000', itemsCount: 12 },
  { id: 5, name: 'Sede Temporal', city: 'Piura', address: 'Jr. Grau 200', phone: '(073) 301-100', itemsCount: 0 }
];

describe('BranchesManagementView & NewWorkModal (RF5.5 / RF7.1 / UI-01)', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('validates branch form inline without native popups and deletes a branch via ConfirmModal', async () => {
    vi.spyOn(apiService, 'getBranches').mockResolvedValue({ status: 'success', data: sampleBranches });
    const createSpy = vi.spyOn(apiService, 'createBranch').mockResolvedValue({ status: 'created', data: sampleBranches[1] });
    const deleteSpy = vi.spyOn(apiService, 'deleteBranch').mockResolvedValue({ status: 'deleted' });

    const wrapper = mount(BranchesManagementView, {
      global: {
        stubs: {
          Teleport: true,
          RouterLink: { template: '<a><slot /></a>' }
        }
      }
    });
    await flushPromises();

    // Open create branch modal and verify reactive inline validation (RF7.1)
    await wrapper.find('button[aria-label="Registrar nueva sede bibliotecaria"]').trigger('click');
    await flushPromises();

    const nameInput = wrapper.find('#branch-name');
    await nameInput.setValue('AB');
    await nameInput.trigger('blur');
    await flushPromises();

    expect(wrapper.text()).toContain('al menos 3 caracteres');
    expect(createSpy).not.toHaveBeenCalled();

    // Fill valid branch data and submit
    await nameInput.setValue('Sede Piura Norte');
    await wrapper.find('#branch-city').setValue('Piura');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(createSpy).toHaveBeenCalledTimes(1);
    expect(createSpy).toHaveBeenCalledWith(expect.objectContaining({
      name: 'Sede Piura Norte',
      city: 'Piura'
    }));

    // Delete branch #5 via ConfirmModal (RF5.5)
    const deleteBtn = wrapper.find('button[aria-label="Eliminar sede Sede Temporal"]');
    expect(deleteBtn.exists()).toBe(true);
    await deleteBtn.trigger('click');
    await flushPromises();

    const confirmDeleteBtn = wrapper.findAll('button').find(b => b.text().includes('Eliminar Sede'));
    expect(confirmDeleteBtn).toBeDefined();
    await confirmDeleteBtn!.trigger('click');
    await flushPromises();

    expect(deleteSpy).toHaveBeenCalledTimes(1);
    expect(deleteSpy).toHaveBeenCalledWith(5);

    // Regression: when delete fails (e.g. 422 branch has items), the confirmation modal still closes cleanly
    deleteSpy.mockRejectedValueOnce({ status: 422, data: { message: 'No se puede eliminar la sede porque cuenta con ejemplares físicos asignados.' } });
    await wrapper.find('button[aria-label="Eliminar sede Sede Lima Central"]').trigger('click');
    await flushPromises();
    const confirmFailBtn = wrapper.findAll('button').find(b => b.text().includes('Eliminar Sede'));
    await confirmFailBtn!.trigger('click');
    await flushPromises();
    expect(wrapper.text()).not.toContain('¿Eliminar sede bibliotecaria?');
  });

  it('reads camelCase nativeName languages and emits clean canonical WorkUpsertRequest from NewWorkModal', async () => {
    vi.spyOn(apiService, 'getLanguages').mockResolvedValue({
      status: 'success',
      data: [{ id: 1, code: 'es', name: 'Spanish', nativeName: 'Español', script: 'Latn' }]
    });

    const wrapper = mount(NewWorkModal, {
      props: {
        isOpen: true,
        branches: sampleBranches
      },
      global: { stubs: { Teleport: true } }
    });
    await flushPromises();

    await wrapper.find('#new-work-title-input').setValue('Tradiciones Peruanas');
    await wrapper.find('#new-work-author-input').setValue('Ricardo Palma');
    await wrapper.find('#new-work-subjects-input').setValue('Historia, Crónica');
    await wrapper.find('#new-work-abstract-input').setValue('Relatos históricos y costumbristas del Perú.');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    const emitted = wrapper.emitted('create-work')?.[0]?.[0] as Record<string, any>;
    expect(emitted).toBeDefined();
    expect(emitted.title).toBe('Tradiciones Peruanas');
    expect(emitted.subjects).toEqual(['Historia', 'Crónica']);
    expect(emitted.original_language).toBe('Español');
    expect(emitted.branch_id).toBe(1);
    expect(emitted.expressions).toBeUndefined();
  });
});
