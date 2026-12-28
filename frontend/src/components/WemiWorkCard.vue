<template>
  <div class="bg-[#F3EFE6] rounded-xl p-5 sm:p-6 flex flex-col justify-between space-y-5 border border-[#E2DAC8] hover:border-[#D8CEBC] hover:shadow-paper-md transition-all duration-200 relative group shadow-paper-sm">
    <!-- Top Bar: Nature of Work & Classification Code -->
    <div class="flex flex-wrap items-center justify-between gap-2.5">
      <!-- Nature / Type of Work Badge -->
      <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-[#F9F6F0] text-[#152219] border border-[#E2DAC8] flex items-center gap-1.5 shadow-2xs">
        <Bookmark class="w-3 h-3 text-[#2D5A3F] shrink-0" />
        <span>{{ work.nature || 'Obra Literaria' }}</span>
      </span>

      <!-- Classification Code / Catalog Reference (Terracota Cuero) -->
      <span class="px-2.5 py-0.5 rounded-md text-[11px] font-mono font-bold bg-[#F2E4DE] text-[#7D3B28] border border-[#C47055]/40 tracking-tight shrink-0 shadow-2xs">
        {{ work.dewey ? `CDD ${work.dewey}` : 'Sin clasificación CDD' }}
      </span>
    </div>

    <!-- Cover + Title & Author Attribution -->
    <div class="flex items-start gap-3.5 sm:gap-4">
      <button
        type="button"
        @click="$emit('select', work)"
        class="shrink-0 rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F] transition-transform duration-200 group-hover:-translate-y-0.5 motion-reduce:transition-none"
        :aria-label="'Ver ficha bibliográfica de ' + work.title"
      >
        <BookCover
          :title="work.title"
          :author="work.author"
          :isbn="coverIsbn"
          size="sm"
        />
      </button>

      <div class="space-y-1.5 min-w-0 flex-1">
        <h3 class="text-lg sm:text-xl font-bold font-serif text-[#152219] leading-snug">
          <button 
            type="button" 
            @click="$emit('select', work)"
            class="text-left hover:text-[#2D5A3F] transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F] rounded"
            :aria-label="'Ver detalle de obra: ' + work.title"
          >
            {{ work.title }}
          </button>
        </h3>
        <p class="text-xs text-[#66756A] font-medium">
          por <span class="text-[#152219] font-bold">{{ work.author }}</span>
          <span v-if="work.yearRange" class="ml-1 text-[#66756A]">({{ work.yearRange }})</span>
        </p>

        <!-- Subject Tags (Acento Terracota / Cuero Envejecido Visible) -->
        <div v-if="work.subjects && work.subjects.length > 0" class="flex flex-wrap gap-1.5 pt-1.5">
          <span 
            v-for="subject in work.subjects" 
            :key="subject"
            class="px-2 py-0.5 rounded-md text-[11px] bg-[#F2E4DE] text-[#7D3B28] border border-[#C47055]/40 font-semibold tracking-wide shadow-2xs"
          >
            {{ subject }}
          </span>
        </div>
      </div>
    </div>

    <!-- Multi-Branch Inventory / Availability Breakdown -->
    <div class="pt-3 border-t border-[#E2DAC8] space-y-2">
      <!-- Positive Availability State -->
      <template v-if="availableTotal > 0">
        <div class="flex items-center justify-between text-xs mb-1.5">
          <span class="font-bold text-[#152219] flex items-center gap-1.5">
            <Building2 class="w-3.5 h-3.5 text-[#2D5A3F]" />
            Sedes con stock disponible:
          </span>
        </div>

        <div class="flex flex-wrap gap-1.5">
          <span 
            v-for="branch in availableBranches" 
            :key="branch.id"
            :class="[
              'px-2.5 py-1 rounded-lg text-xs font-medium flex items-center gap-1.5 border transition-all',
              branch.id === currentBranchId 
                ? 'bg-[#E9F2EB] text-[#2D5A3F] border-[#2D5A3F]/40 font-bold' 
                : 'bg-[#F9F6F0] text-[#334237] border-[#E2DAC8]'
            ]"
          >
            <span class="w-1.5 h-1.5 rounded-full bg-[#2D5A3F] shrink-0"></span>
            <span>{{ branch.shortName }} ({{ branch.count }})</span>
          </span>
        </div>
      </template>

      <!-- Zero Stock Empty State (Terracota Warm Parchment Container RF7.4 / US6-04) -->
      <template v-else>
        <div class="bg-folium-parchment/60 border border-folium-border-subtle rounded-lg p-3.5 my-3 text-center space-y-1">
          <p class="text-xs font-semibold text-folium-terracotta-deep flex items-center justify-center gap-1.5">
            <PackageX class="w-4 h-4 text-folium-terracotta shrink-0" />
            Sin ejemplares físicos disponibles actualmente en red
          </p>
          <p v-if="userReservation?.status === 'ready'" class="text-[11px] font-semibold text-[#2D5A3F]">
            ¡Tu ejemplar {{ userReservation.assignedItem?.barcode || '' }} está listo para retiro en {{ userReservation.pickupBranch?.name || 'tu sede' }}!
          </p>
          <p v-else-if="userReservation?.status === 'pending'" class="text-[11px] font-semibold text-[#2D5A3F]">
            Reserva registrada en cola (Turno #{{ userReservation.queuePosition || 1 }}). Te notificaremos al devolverse un ejemplar.
          </p>
          <p v-else class="text-[11px] text-folium-sage">
            Puedes unirte a la cola de reservas para recibir asignación automática al próximo retorno.
          </p>
        </div>
      </template>
    </div>

    <!-- Action Bar (44px Minimum Touch Targets) -->
    <div class="pt-2 flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
      <button 
        v-if="availableTotal > 0"
        type="button"
        @click="$emit('select', work)"
        :aria-label="'Préstamo inmediato de ' + work.title"
        class="w-full sm:flex-1 py-3 px-4 min-h-[44px] rounded-xl bg-folium-forest hover:bg-folium-forest-hover text-folium-ivory text-xs font-bold tracking-wide transition-all shadow-sm flex items-center justify-center gap-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
      >
        <BookOpen class="w-3.5 h-3.5" />
        <span>Préstamo inmediato</span>
      </button>

      <button 
        v-else
        type="button"
        @click="handleReservationAction"
        :aria-pressed="!!userReservation"
        :aria-label="(userReservation ? 'Cancelar reserva de ' : 'Reservar turno en cola FIFO para ') + work.title"
        :class="[
          'w-full sm:flex-1 py-3 px-4 min-h-[44px] rounded-xl text-xs font-bold transition-all flex items-center justify-center gap-2 focus-visible:outline-2 focus-visible:outline-offset-2',
          userReservation
            ? 'bg-[#E9F2EB] text-[#2D5A3F] border border-[#2D5A3F]/30 hover:bg-[#DCEDE0] focus-visible:outline-[#2D5A3F]'
            : 'bg-[#F9EDED] hover:bg-[#F2DFDF] text-[#8C433E] border border-[#8C433E]/30 focus-visible:outline-[#8C433E]'
        ]"
      >
        <Check v-if="userReservation" class="w-3.5 h-3.5 text-[#2D5A3F]" />
        <Bell v-else class="w-3.5 h-3.5 text-[#8C433E]" />
        <span v-if="userReservation?.status === 'ready'">Lista para Retiro · Cancelar</span>
        <span v-else-if="userReservation">En Cola (Turno #{{ userReservation.queuePosition || 1 }}) · Cancelar</span>
        <span v-else>Reservar Turno</span>
      </button>

      <button 
        type="button"
        @click="$emit('request-ill', work)"
        :disabled="availableTotal === 0"
        :aria-label="'Solicitar préstamo intersede de ' + work.title"
        :class="[
          'py-3 px-3 min-h-[44px] rounded-xl text-xs font-semibold transition-all flex items-center justify-center gap-1.5 border focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#7D3B28]',
          availableTotal > 0 
            ? 'bg-[#F2E4DE] hover:bg-[#EAD5CD] text-[#7D3B28] border-[#C47055]/40' 
            : 'bg-[#EBE5D8] text-[#7D8D81] border-[#E2DAC8] cursor-not-allowed opacity-50'
        ]"
        title="Solicitar préstamo entre sedes"
      >
        <Truck class="w-3.5 h-3.5" />
        <span>Préstamo intersede</span>
      </button>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { BookOpen, Building2, Truck, PackageX, Bell, Check, Bookmark } from 'lucide-vue-next';
import BookCover from './BookCover.vue';

const props = defineProps({
  work: { type: Object, required: true },
  branches: { type: Array, required: true },
  currentBranchId: { type: Number, default: 1 },
  userReservation: { type: Object, default: null }
});

const emit = defineEmits(['select', 'request-ill', 'reserve-work', 'cancel-reservation']);

const coverIsbn = computed(() => {
  if (props.work?.primaryIsbn) return props.work.primaryIsbn;
  const expressions = props.work?.expressions || [];
  for (const expr of expressions) {
    for (const manif of expr?.manifestations || []) {
      if (manif?.isbn && String(manif.isbn).trim() !== '') {
        return String(manif.isbn).trim();
      }
    }
  }
  return null;
});

const handleReservationAction = () => {
  if (props.userReservation) {
    emit('cancel-reservation', props.userReservation);
  } else {
    emit('reserve-work', props.work);
  }
};

// Calculate total available physical copies directly from WorkSummaryResource
const availableTotal = computed(() => {
  if (typeof props.work.availableCount === 'number') {
    return props.work.availableCount;
  }
  return (props.work.branchAvailability || []).reduce((sum, b) => sum + Number(b.availableCount || 0), 0);
});

// Compute only branches that have available physical stock (count > 0)
const availableBranches = computed(() => {
  const breakdown = Array.isArray(props.work.branchAvailability) ? props.work.branchAvailability : [];
  return breakdown
    .filter(entry => Number(entry.availableCount || 0) > 0)
    .map(entry => {
      const name = String(entry.branchName || `Sede #${entry.branchId}`);
      return {
        id: Number(entry.branchId),
        name,
        shortName: name.replace(/^Sede\s+/i, ''),
        count: Number(entry.availableCount)
      };
    });
});
</script>
