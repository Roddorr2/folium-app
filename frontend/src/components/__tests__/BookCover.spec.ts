import { describe, it, expect } from 'vitest';
import { mount } from '@vue/test-utils';
import BookCover from '../BookCover.vue';

describe('BookCover', () => {
  it('renders a typographic fallback when no ISBN is provided', () => {
    const wrapper = mount(BookCover, {
      props: {
        title: 'Comentarios Reales de los Incas',
        author: 'Inca Garcilaso de la Vega'
      }
    });

    expect(wrapper.find('img').exists()).toBe(false);
    expect(wrapper.attributes('role')).toBe('img');
    expect(wrapper.attributes('aria-label')).toBe('Portada tipográfica de Comentarios Reales de los Incas');
    expect(wrapper.text()).toContain('Comentarios Reales de los Incas');
    expect(wrapper.text()).toContain('Inca Garcilaso de la Vega');
  });

  it('builds a sanitized Open Library Covers URL with lazy loading when ISBN is provided', () => {
    const wrapper = mount(BookCover, {
      props: {
        title: 'Cien Años de Soledad',
        author: 'Gabriel García Márquez',
        isbn: '978-0-06-088328-7'
      }
    });

    const img = wrapper.find('img');
    expect(img.exists()).toBe(true);
    expect(img.attributes('src')).toBe('https://covers.openlibrary.org/b/isbn/9780060883287-M.jpg?default=false');
    expect(img.attributes('loading')).toBe('lazy');
    expect(img.attributes('alt')).toBe('Portada de Cien Años de Soledad');
  });

  it('falls back gracefully to the typographic cover when the image errors', async () => {
    const wrapper = mount(BookCover, {
      props: {
        title: 'Tradiciones Peruanas',
        author: 'Ricardo Palma',
        isbn: '978-612-4000-01-9'
      }
    });

    const img = wrapper.find('img');
    expect(img.exists()).toBe(true);

    await img.trigger('error');

    expect(wrapper.find('img').exists()).toBe(false);
    expect(wrapper.attributes('role')).toBe('img');
    expect(wrapper.text()).toContain('Tradiciones Peruanas');
  });

  it('deterministically assigns forest green or garnet palette from the title', () => {
    const a = mount(BookCover, { props: { title: 'Obra A' } });
    const aRepeat = mount(BookCover, { props: { title: 'Obra A' } });
    const paletteClasses = ['bg-[#2D5A3F]', 'bg-[#7B3632]'];

    const aPalette = paletteClasses.find(c => a.classes().includes(c));
    const aRepeatPalette = paletteClasses.find(c => aRepeat.classes().includes(c));
    expect(aPalette).toBeDefined();
    expect(aPalette).toBe(aRepeatPalette);
  });
});
