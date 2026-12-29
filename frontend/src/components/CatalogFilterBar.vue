<template>
  <div class="space-y-2.5" role="search" aria-label="Buscador y filtros del catálogo bibliográfico">
    <!-- Main High-Speed Search Form (Flex row so input never collides with right controls) -->
    <form
      @submit.prevent="handleSearchSubmit"
      class="min-h-[48px] bg-[#FDFBF7] rounded-xl border-2 border-[#D8CEBC] focus-within:border-[#2D5A3F] focus-within:ring-4 focus-within:ring-[#2D5A3F]/10 shadow-[0_6px_24px_rgba(28,36,30,0.05)] flex items-center gap-2 pl-3.5 pr-1.5 py-1 transition-all"
    >
      <Search class="w-5 h-5 text-[#6E7B72] shrink-0 stroke-[1.75]" aria-hidden="true" />
      <label for="catalog-search-input" class="sr-only">Buscar por título, autoría, materia o signatura</label>
      <input
        id="catalog-search-input"
        ref="searchInputRef"
        :value="searchQuery"
        @input="$emit('update:searchQuery', $event.target.value)"
        @focus="isInputFocused = true"
        @blur="isInputFocused = false"
        @keydown.escape="handleEscape"
        type="search"
        :placeholder="searchPlaceholder"
        class="catalog-search-input flex-1 min-w-0 bg-transparent text-[#152219] placeholder-[#7D8D81] focus:outline-none text-sm font-sans font-medium"
      />

      <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
        <!-- Clear search query button -->
        <button
          v-if="searchQuery"
          type="button"
          @click="clearSearch"
          class="p-1.5 sm:p-2 min-w-[34px] min-h-[34px] flex items-center justify-center text-[#7D8D81] hover:text-[#152219] hover:bg-[#EBE5D8]/70 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F] rounded-lg"
          aria-label="Limpiar término de búsqueda"
          title="Limpiar búsqueda (Esc)"
        >
          <X class="w-4 h-4" aria-hidden="true" />
        </button>

        <!-- OS-aware Keyboard Shortcut Hint (hidden on touch devices, while focused, or when query is present) -->
        <kbd
          v-if="!isInputFocused && !searchQuery"
          class="shortcut-hint hidden sm:inline-flex items-center gap-0.5 text-[10px] font-mono text-[#6E7B72] border border-[#D5CCBA] rounded-md px-1.5 py-1 bg-[#F5EFE3]/90 font-semibold leading-none shadow-2xs select-none"
          :title="`Atajo de teclado: ${shortcutLabel}`"
          aria-hidden="true"
        >
          {{ shortcutLabel }}
        </kbd>

        <!-- Search Trigger Button -->
        <button
          type="submit"
          aria-label="Ejecutar búsqueda en catálogo"
          class="bg-[#2D5A3F] hover:bg-[#1E3E2B] text-[#FAF8F2] px-4 sm:px-5 h-9 min-h-[36px] font-semibold rounded-lg shadow-sm flex items-center justify-center text-xs sm:text-sm transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
        >
          <span>Buscar</span>
        </button>
      </div>
    </form>

    <!-- Row 1: Facet Selects (2-column compact row on mobile, inline on sm+) + Result Counter -->
    <div class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center justify-between gap-2 text-xs">
      <div class="grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-2 w-full sm:w-auto">
        <!-- Filter by Branch -->
        <div class="flex items-center gap-1.5 bg-[#FAF8F3] px-2.5 py-1.5 rounded-lg border border-[#DBD2C0] focus-within:border-[#2D5A3F] focus-within:ring-2 focus-within:ring-[#2D5A3F]/15 min-h-[40px] sm:min-h-[38px] min-w-0 transition-all">
          <Building2 class="w-3.5 h-3.5 text-[#2D5A3F] stroke-[1.5] shrink-0" aria-hidden="true" />
          <label for="filter-branch-select" class="hidden sm:inline text-[#7D8D81] font-medium text-xs shrink-0">Sede:</label>
          <select
            id="filter-branch-select"
            :value="selectedBranch"
            @change="$emit('update:selectedBranch', $event.target.value)"
            aria-label="Filtrar catálogo por sede de la red"
            class="w-full sm:w-auto min-w-0 bg-transparent text-[#1C241E] font-medium focus:outline-none cursor-pointer text-xs truncate"
          >
            <option value="all">Todas las Sedes</option>
            <option v-for="branch in branches" :key="branch.id" :value="branch.id">
              {{ branch.name }}
            </option>
          </select>
        </div>

        <!-- Filter by Availability Status -->
        <div class="flex items-center gap-1.5 bg-[#FAF8F3] px-2.5 py-1.5 rounded-lg border border-[#DBD2C0] focus-within:border-[#2D5A3F] focus-within:ring-2 focus-within:ring-[#2D5A3F]/15 min-h-[40px] sm:min-h-[38px] min-w-0 transition-all">
          <CheckCircle2 class="w-3.5 h-3.5 text-[#3E6B48] stroke-[1.5] shrink-0" aria-hidden="true" />
          <label for="filter-status-select" class="hidden sm:inline text-[#7D8D81] font-medium text-xs shrink-0">Estado:</label>
          <select
            id="filter-status-select"
            :value="selectedStatus"
            @change="$emit('update:selectedStatus', $event.target.value)"
            aria-label="Filtrar catálogo por estado de disponibilidad"
            class="w-full sm:w-auto min-w-0 bg-transparent text-[#1C241E] font-medium focus:outline-none cursor-pointer text-xs truncate"
          >
            <option value="all">Todos los Estados</option>
            <option value="Disponible">Disponible</option>
            <option value="En Tránsito (ILL)">En Tránsito (ILL)</option>
            <option value="Prestado">Prestado</option>
            <option value="Reservado">Reservado</option>
          </select>
        </div>
      </div>

      <!-- Result Counter & Clear Action -->
      <div class="flex items-center gap-3 ml-auto">
        <!-- Visually Hidden Screen Reader Live Region Announcer (WCAG 2.1 AA) -->
        <div class="sr-only" aria-live="polite" aria-atomic="true">
          {{ filteredCount }} obras encontradas para la búsqueda actual
        </div>

        <span class="text-[#7D8D81] font-mono text-[11px]" aria-live="polite">
          Mostrando <strong class="text-[#1C241E]">{{ filteredCount }}</strong> de <strong class="text-[#1C241E]">{{ totalCount }}</strong> títulos catalogados
        </span>
        <button
          v-if="hasActiveFilters"
          type="button"
          @click="$emit('clear-filters')"
          aria-label="Limpiar todos los filtros activos"
          class="text-xs text-[#8C433E] hover:underline font-medium flex items-center gap-1 transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8C433E] rounded px-1"
        >
          <RotateCcw class="w-3 h-3" aria-hidden="true" />
          <span>Limpiar filtros</span>
        </button>
      </div>
    </div>

    <!-- Row 2: Subject Quick Filter Chips (available on all viewports: scrollable on mobile, compact single-row on desktop) -->
    <div
      v-if="subjects && subjects.length > 0"
      class="subject-chips flex items-center gap-1 sm:gap-1.5 overflow-x-auto sm:overflow-visible sm:flex-wrap no-scrollbar py-0.5 text-xs"
      role="group"
      aria-label="Filtro rápido por materia"
    >
      <span class="inline-flex items-center gap-1 text-[#3C4A40] font-semibold text-[11px] mr-0.5 shrink-0">
        <Tag class="w-3 h-3 text-[#9E4E36] stroke-[1.75]" aria-hidden="true" />
        <span>Materias:</span>
      </span>
      <button
        v-for="subject in subjects"
        :key="subject"
        type="button"
        @click="$emit('toggle-subject', subject)"
        :aria-pressed="activeSubjects.includes(subject)"
        :aria-label="'Filtrar por materia ' + subject"
        :class="[
          'px-2 py-1 min-h-[28px] rounded-md text-[10.5px] font-semibold leading-tight transition-all border shadow-2xs shrink-0 whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#7D3B28]',
          activeSubjects.includes(subject)
            ? 'bg-[#9E4E36] text-[#F9F6F0] border-[#7D3B28]'
            : 'bg-[#F2E4DE] text-[#7D3B28] border-[#C47055]/40 hover:bg-[#E8D5CE]'
        ]"
      >
        {{ subject }}
      </button>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Search, X, Building2, CheckCircle2, Tag, RotateCcw } from 'lucide-vue-next';

const props = defineProps({
  searchQuery: { type: String, default: '' },
  selectedBranch: { type: [String, Number], default: 'all' },
  selectedStatus: { type: String, default: 'all' },
  branches: { type: Array, required: true },
  subjects: { type: Array, default: () => ['Botánica Neotropical', 'Taxonomía', 'Historia Natural', 'Realismo Mágico'] },
  activeSubjects: { type: Array, default: () => [] },
  totalCount: { type: Number, default: 0 },
  filteredCount: { type: Number, default: 0 },
  hasActiveFilters: { type: Boolean, default: false }
});

const emit = defineEmits(['update:searchQuery', 'update:selectedBranch', 'update:selectedStatus', 'toggle-subject', 'clear-filters']);

const detectMacPlatform = () => {
  if (typeof navigator === 'undefined') return false;
  const uaPlatform = navigator.userAgentData?.platform || navigator.platform || navigator.userAgent || '';
  return /mac|iphone|ipad|ipod/i.test(uaPlatform);
};

const searchInputRef = ref(null);
const isInputFocused = ref(false);
const isMobile = ref(false);
const isMac = ref(detectMacPlatform());

const shortcutLabel = computed(() => (isMac.value ? '⌘K' : 'Ctrl K'));

const updateViewport = () => {
  if (typeof window !== 'undefined') {
    isMobile.value = window.innerWidth < 640;
  }
};

const focusSearchInput = () => {
  const input = searchInputRef.value;
  if (!input) return;
  input.focus();
  if (typeof input.select === 'function' && input.value) {
    input.select();
  }
};

const clearSearch = () => {
  emit('update:searchQuery', '');
  searchInputRef.value?.focus();
};

const handleEscape = () => {
  if (props.searchQuery) {
    emit('update:searchQuery', '');
  } else {
    searchInputRef.value?.blur();
  }
};

const handleSearchSubmit = () => {
  if (!props.searchQuery.trim()) {
    focusSearchInput();
    return;
  }
  if (typeof document !== 'undefined') {
    const resultsEl = document.getElementById('catalog-results');
    if (resultsEl && typeof resultsEl.scrollIntoView === 'function') {
      const prefersReducedMotion = typeof window !== 'undefined'
        && typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
      resultsEl.scrollIntoView({ behavior: prefersReducedMotion ? 'auto' : 'smooth', block: 'start' });
    }
  }
};

const handleGlobalKeydown = (event) => {
  if (event.defaultPrevented || event.altKey || event.shiftKey) return;
  const isShortcut = (isMac.value ? event.metaKey && !event.ctrlKey : event.ctrlKey && !event.metaKey)
    && event.key.toLowerCase() === 'k';
  if (!isShortcut) return;

  // Do not hijack shortcut when a modal dialog is open
  if (typeof document !== 'undefined' && document.querySelector('[role="dialog"][aria-modal="true"]')) {
    return;
  }

  event.preventDefault();
  focusSearchInput();
};

onMounted(() => {
  updateViewport();
  window.addEventListener('resize', updateViewport, { passive: true });
  window.addEventListener('keydown', handleGlobalKeydown);
});

onUnmounted(() => {
  window.removeEventListener('resize', updateViewport);
  window.removeEventListener('keydown', handleGlobalKeydown);
});

const searchPlaceholder = computed(() => {
  return isMobile.value
    ? 'Buscar en el catálogo...'
    : 'Buscar por título, autoría, materia o signatura...';
});
</script>

<style scoped>
/* Hide browser's native clear icon since we render our own accessible button */
.catalog-search-input::-webkit-search-cancel-button {
  -webkit-appearance: none;
  appearance: none;
}

/* Hide keyboard shortcut hint on touch-primary devices */
@media (hover: none) and (pointer: coarse) {
  .shortcut-hint {
    display: none;
  }
}

/* Subtle right fade on mobile so horizontal chip scrolling is discoverable */
@media (max-width: 639.98px) {
  .subject-chips {
    mask-image: linear-gradient(to right, #000 0, #000 calc(100% - 24px), transparent 100%);
    padding-inline-end: 20px;
  }
}
</style>
