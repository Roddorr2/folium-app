<template>
  <div class="space-y-4 sm:space-y-5 lg:space-y-6">
    <!-- Editorial Hero Section -->
    <section class="text-center max-w-5xl mx-auto pt-1 sm:pt-4 lg:pt-7 pb-0.5 sm:pb-2 lg:pb-3 px-2">
      <h2 class="font-serif font-bold text-3xl sm:text-4xl lg:text-[54px] xl:text-6xl text-[#152219] leading-[1.1] tracking-tight">
        El Archivo Vivo de Nuestra Red
        <span class="font-serif italic font-medium text-xl lg:text-2xl text-[#2D5A3F] mt-2 block">
          Catálogo Colectivo &amp; Fondo Bibliográfico
        </span>
      </h2>

      <p class="text-[#3C4A40] text-sm sm:text-base lg:text-[17px] max-w-2xl mx-auto leading-relaxed mt-3 font-sans">
        Consulta volúmenes, ediciones históricas y ejemplares disponibles para préstamo en sala o traslado intersede entre nuestras {{ branches.length || 4 }} sucursales.
      </p>
    </section>

    <!-- Network Stats Overview -->
    <BranchStatsOverview 
      :is-loading="isLoading"
      :total-works="works.length"
      :total-manifestations="totalManifestationsCount"
      :total-items="totalItemsCount"
      :total-branches="branches.length"
      :in-transit-count="activeInTransitCount"
    />

    <!-- Lithographic Ornamental Divider -->
    <div class="relative flex items-center justify-center py-1 sm:py-2" aria-hidden="true">
      <div class="border-t border-[#DFD6C4] w-full"></div>
      <span class="absolute px-3.5 bg-[#F9F6F0] text-[#2D5A3F] text-sm leading-none select-none font-serif">❖</span>
    </div>

    <!-- Filter & Search Controls -->
    <CatalogFilterBar 
      :search-query="searchQuery"
      :selected-branch="selectedBranch"
      :selected-status="selectedStatus"
      :branches="branches"
      :subjects="availableSubjects"
      :active-subjects="activeSubjects"
      :total-count="works.length"
      :filtered-count="filteredWorks.length"
      :has-active-filters="hasActiveFilters"
      @update:searchQuery="$emit('update:searchQuery', $event)"
      @update:selectedBranch="$emit('update:selectedBranch', $event)"
      @update:selectedStatus="$emit('update:selectedStatus', $event)"
      @toggle-subject="$emit('toggle-subject', $event)"
      @clear-filters="$emit('clear-filters')"
    />

    <!-- Active Reader Reservations Banner (RF2.4 / US3-02) -->
    <section
      v-if="userReservations.length > 0"
      class="paper-card rounded-2xl p-4 sm:p-5 border border-[#2D5A3F]/25 bg-[#F4F8F4] space-y-3"
      aria-label="Mis reservas activas"
    >
      <div class="flex items-center justify-between gap-2">
        <h3 class="text-sm font-bold font-serif text-[#1C241E] flex items-center gap-2">
          <Bookmark class="w-4 h-4 text-[#2D5A3F]" />
          <span>Mis Reservas Activas ({{ userReservations.length }})</span>
        </h3>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        <div
          v-for="res in userReservations"
          :key="res.id"
          class="p-3.5 rounded-xl bg-[#FAF7F0] border border-[#E3DAC9] flex items-center justify-between gap-3"
        >
          <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-1.5">
              <span
                class="px-2 py-0.5 rounded-full text-[10px] font-bold border"
                :class="res.status === 'ready'
                  ? 'bg-[#E9F2EB] text-[#2D5A3F] border-[#2D5A3F]/30'
                  : 'bg-[#F5EFEB] text-[#9E4E36] border-[#9E4E36]/30'"
              >
                {{ res.status === 'ready' ? 'Lista para Retiro' : `En Cola · Turno #${res.queuePosition || 1}` }}
              </span>
              <span v-if="res.assignedItem?.barcode" class="font-mono text-[10px] font-semibold text-[#1C241E] bg-[#EBE5D8] px-2 py-0.5 rounded">
                {{ res.assignedItem.barcode }}
              </span>
            </div>
            <p class="font-serif font-bold text-xs sm:text-sm text-[#1C241E] truncate">
              {{ res.work?.title || `Obra #${res.work?.id}` }}
            </p>
            <p class="text-[11px] text-[#4A584E]">
              Retiro en <strong class="text-[#1C241E]">{{ res.pickupBranch?.name || 'Sede seleccionada' }}</strong>
              <span v-if="res.expiresAt"> · Vence: {{ formatExpiry(res.expiresAt) }}</span>
            </p>
          </div>

          <button
            type="button"
            @click="$emit('cancel-reservation', res)"
            class="px-3 py-1.5 rounded-lg bg-[#F9EDED] hover:bg-[#F2DFDF] text-[#8C433E] border border-[#8C433E]/30 text-[11px] font-bold shrink-0 transition-colors"
          >
            Cancelar
          </button>
        </div>
      </div>
    </section>

    <!-- Works Grid -->
    <section id="catalog-results" class="pt-0.5 sm:pt-1 space-y-3.5 scroll-mt-24">
      <div class="flex items-center justify-between">
        <h3 class="text-lg sm:text-xl font-bold font-serif text-[#1C241E] flex items-center gap-2">
          <BookOpen class="w-4 h-4 sm:w-5 sm:h-5 text-[#2D5A3F]" />
          <span>Obras y Acervo Bibliográfico</span>
        </h3>
      </div>

      <!-- Skeleton Grid when Loading -->
      <div v-if="isLoading" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <div 
          v-for="n in 6" 
          :key="'reader-skeleton-' + n"
          class="paper-card rounded-2xl border border-[#E3DAC9] p-6 space-y-4 shadow-paper-sm animate-pulse flex flex-col justify-between"
        >
          <div class="space-y-3">
            <div class="flex items-center justify-between">
              <div class="h-5 w-20 bg-[#E8E2D5] rounded-md"></div>
              <div class="h-5 w-28 bg-[#E8E2D5] rounded-full"></div>
            </div>
            <div class="flex items-start gap-3.5 pt-1">
              <div class="w-20 aspect-[2/3] bg-[#E8E2D5] rounded-lg shrink-0"></div>
              <div class="space-y-2 flex-1">
                <div class="h-6 w-5/6 bg-[#E8E2D5] rounded"></div>
                <div class="h-4 w-1/2 bg-[#EDE7DC] rounded"></div>
                <div class="flex gap-2 pt-1">
                  <div class="h-5 w-16 bg-[#EDE7DC] rounded-md"></div>
                  <div class="h-5 w-20 bg-[#EDE7DC] rounded-md"></div>
                </div>
              </div>
            </div>
          </div>
          <div class="pt-4 border-t border-[#E3DAC9] flex items-center justify-between gap-2">
            <div class="h-4 w-24 bg-[#E8E2D5] rounded"></div>
            <div class="h-9 w-28 bg-[#E8E2D5] rounded-xl"></div>
          </div>
        </div>
      </div>

      <!-- Actual Works Grid -->
      <div v-else-if="filteredWorks.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        <WemiWorkCard 
          v-for="work in filteredWorks"
          :key="work.id"
          :work="work"
          :branches="branches"
          :current-branch-id="currentBranchId"
          :user-reservation="findUserReservation(work.id)"
          @select="$emit('open-work-detail', work)"
          @request-ill="$emit('open-ill-modal', work)"
          @reserve-work="$emit('reserve-work', work)"
          @cancel-reservation="$emit('cancel-reservation', $event)"
        />
      </div>

      <!-- Empty State -->
      <div v-else class="paper-card rounded-xl p-12 text-center space-y-4 max-w-xl mx-auto">
        <SearchX class="w-12 h-12 text-[#7D8D81] mx-auto stroke-[1.5]" />
        <h4 class="text-lg font-bold font-serif text-[#1C241E]">No se encontraron registros</h4>
        <p class="text-xs text-[#4A584E]">
          No existen obras en el catálogo que coincidan con tu búsqueda o los filtros aplicados.
        </p>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { BookOpen, SearchX, Bookmark } from 'lucide-vue-next';
import BranchStatsOverview from '../components/BranchStatsOverview.vue';
import CatalogFilterBar from '../components/CatalogFilterBar.vue';
import WemiWorkCard from '../components/WemiWorkCard.vue';

const props = defineProps({
  works: { type: Array, default: () => [] },
  branches: { type: Array, default: () => [] },
  currentBranchId: { type: Number, default: 1 },
  searchQuery: { type: String, default: '' },
  serverSearchActive: { type: Boolean, default: false },
  selectedBranch: { type: [String, Number], default: 'all' },
  selectedStatus: { type: String, default: 'all' },
  activeSubjects: { type: Array, default: () => [] },
  illTransfers: { type: Array, default: () => [] },
  activeInTransitCount: { type: Number, default: 0 },
  userReservations: { type: Array, default: () => [] },
  isLoading: { type: Boolean, default: false }
});

defineEmits([
  'update:searchQuery',
  'update:selectedBranch',
  'update:selectedStatus',
  'toggle-subject',
  'clear-filters',
  'open-work-detail',
  'open-ill-modal',
  'reserve-work',
  'cancel-reservation'
]);

const findUserReservation = (workId) => {
  return props.userReservations.find(r => Number(r.work?.id) === Number(workId)) || null;
};

const formatExpiry = (iso) => {
  if (!iso) return '';
  try {
    return new Date(iso).toLocaleString('es-PE', {
      month: 'short',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit'
    });
  } catch {
    return String(iso);
  }
};

const availableSubjects = [
  'Literatura Latinoamericana',
  'Realismo Mágico',
  'Botánica Neotropical', 
  'Historia de la Ciencia', 
  'Pensamiento Crítico',
  'Ciencia Ficción / Distopía',
  'Ensayos e Iconografía'
];

const filteredWorks = computed(() => {
  const q = props.searchQuery.trim().toLowerCase();
  const branchFilter = props.selectedBranch;
  const statusFilter = props.selectedStatus;
  const subjectFilters = props.activeSubjects;

  return props.works.filter(work => {
    // 1. Text search: skip strict client-side substring filtering when server typo-tolerant search already filtered results (RF4.1)
    if (q && !props.serverSearchActive) {
      const titleMatch = String(work.title || '').toLowerCase().includes(q);
      const authorMatch = String(work.author || '').toLowerCase().includes(q);
      const deweyMatch = String(work.dewey || '').toLowerCase().includes(q);
      const subjectMatch = (work.subjects || []).some(sub => String(sub).toLowerCase().includes(q));
      if (!titleMatch && !authorMatch && !deweyMatch && !subjectMatch) {
        return false;
      }
    }

    // 2. Subject chips filter
    if (subjectFilters.length > 0) {
      const workSubjects = (work.subjects || []).map(s => String(s).toLowerCase());
      const hasSubject = subjectFilters.some(activeSub =>
        workSubjects.some(ws => ws.includes(activeSub.toLowerCase()) || activeSub.toLowerCase().includes(ws))
      );
      if (!hasSubject) return false;
    }

    // 3. Branch availability filter over pre-aggregated branchAvailability
    if (branchFilter !== 'all') {
      const hasAtBranch = (work.branchAvailability || []).some(
        b => Number(b.branchId) === Number(branchFilter) && Number(b.availableCount) > 0
      );
      if (!hasAtBranch) return false;
    }

    // 4. Status filter (Disponible works client-side from availableCount; other statuses also supported via server query)
    if (statusFilter === 'Disponible') {
      if (Number(work.availableCount || 0) <= 0) return false;
    }

    return true;
  });
});

const hasActiveFilters = computed(() => {
  return !!props.searchQuery || props.selectedBranch !== 'all' || props.selectedStatus !== 'all' || props.activeSubjects.length > 0;
});

const totalManifestationsCount = computed(() => {
  return props.works.reduce((sum, w) => sum + Number(w.manifestationsCount || 0), 0);
});

const totalItemsCount = computed(() => {
  return props.works.reduce((sum, w) => sum + Number(w.totalItemsCount || 0), 0);
});
</script>
