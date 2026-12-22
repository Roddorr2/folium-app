import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import WorkWemiManagerModal from '../WorkWemiManagerModal.vue';
import { apiService } from '../../services/api';

const sampleWorkDetail = {
  id: 101,
  title: 'Cien Años de Soledad',
  abstract: 'Crónica de Macondo.',
  dewey: '863.64 G25',
  nature: 'Novela',
  originalLanguage: 'Español',
  availableCount: 1,
  authors: [{ id: 1, name: 'Gabriel García Márquez' }],
  subjects: [{ id: 1, name: 'Realismo Mágico' }],
  expressions: [
    {
      id: 1,
      type: 'Texto Impreso',
      revisionYear: 1967,
      description: 'Edición original',
      language: { id: 1, code: 'es', name: 'Spanish', nativeName: 'Español' },
      manifestations: [
        {
          id: 1,
          isbn: '978-84-204-7183-9',
          publisher: 'Alfaguara',
          publicationYear: 2007,
          format: 'Tapa Dura Conmemorativa',
          items: [
            {
              id: 3,
              barcode: 'CAS-N1',
              shelfLocation: 'ESTANTE-A04',
              status: 'available',
              homeBranchId: 1,
              currentBranch: { id: 1, name: 'Sede Lima Central' }
            }
          ]
        }
      ]
    }
  ]
};

describe('WorkWemiManagerModal (RF1.1–RF1.4 / US2-02)', () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  it('loads WEMI hierarchy and supports batch item registration with mandatory branch validation', async () => {
    vi.spyOn(apiService, 'getWorkById').mockResolvedValue({ status: 'success', data: sampleWorkDetail });
    vi.spyOn(apiService, 'getLanguages').mockResolvedValue({
      status: 'success',
      data: [{ id: 1, code: 'es', name: 'Spanish', nativeName: 'Español', script: 'Latn' }]
    });
    const batchSpy = vi.spyOn(apiService, 'batchCreateItems').mockResolvedValue({
      status: 'created',
      message: 'Se registraron 10 ejemplares con códigos de barras secuenciales únicos.',
      count: 10,
      data: []
    });

    const wrapper = mount(WorkWemiManagerModal, {
      props: {
        isOpen: false,
        work: { id: 101, title: 'Cien Años de Soledad' },
        branches: [
          { id: 1, name: 'Sede Lima Central' },
          { id: 3, name: 'Sede Cusco' }
        ]
      },
      global: { stubs: { Teleport: true } }
    });

    await wrapper.setProps({ isOpen: true });
    await flushPromises();

    expect(wrapper.text()).toContain('Tapa Dura Conmemorativa');
    expect(wrapper.text()).toContain('CAS-N1');

    // Open Batch Item Creation (Alta Masiva) form on manifestation #1
    const batchBtn = wrapper.findAll('button').find(b => b.text().includes('Alta Masiva (Lote)'));
    expect(batchBtn).toBeDefined();
    await batchBtn!.trigger('click');
    await flushPromises();

    // Set quantity = 10 and shelf = ESTANTE-LOTE and submit
    await wrapper.find('#item-qty-1').setValue(10);
    await wrapper.find('#item-shelf-1').setValue('ESTANTE-LOTE');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(batchSpy).toHaveBeenCalledTimes(1);
    expect(batchSpy).toHaveBeenCalledWith(1, {
      branch_id: 1,
      quantity: 10,
      shelf_location: 'ESTANTE-LOTE'
    });
    expect(wrapper.emitted('catalog-updated')).toBeTruthy();
  });
});
