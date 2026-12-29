<template>
  <div class="bg-[#F7F4EC] border border-[#E2DAC8] rounded-xl shadow-[0_2px_12px_rgba(28,36,30,0.03)] overflow-hidden">
    <div class="grid grid-cols-2 lg:grid-cols-4">
      <!-- Metric 1: Títulos Registrados -->
      <div class="px-3.5 py-3 sm:px-5 sm:py-3.5 border-r border-b lg:border-b-0 border-[#E2DAC8] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5 sm:gap-3">
        <!-- Mobile top row: icon + number -->
        <div class="flex items-center gap-2 sm:hidden">
          <div class="w-6 h-6 rounded-md bg-[#EAE4D7]/70 text-[#2D5A3F] flex items-center justify-center shrink-0">
            <BookOpen class="w-3.5 h-3.5 stroke-[1.75]" aria-hidden="true" />
          </div>
          <div v-if="isLoading" class="h-6 w-10 bg-[#E8E2D5] rounded animate-pulse"></div>
          <p v-else class="font-serif font-bold text-2xl leading-none text-[#152219] tracking-tight">
            {{ titlesValue }}
          </p>
        </div>

        <div class="flex items-center gap-2 min-w-0">
          <div class="hidden sm:flex w-7 h-7 rounded-lg bg-[#EAE4D7]/70 text-[#2D5A3F] items-center justify-center shrink-0">
            <BookOpen class="w-3.5 h-3.5 stroke-[1.75]" aria-hidden="true" />
          </div>
          <span class="text-xs font-semibold text-[#334237] leading-snug">Títulos registrados</span>
        </div>

        <div v-if="isLoading" class="hidden sm:block h-7 w-10 bg-[#E8E2D5] rounded animate-pulse shrink-0"></div>
        <p v-else class="hidden sm:block font-serif font-bold text-[26px] leading-none text-[#152219] tracking-tight shrink-0">
          {{ titlesValue }}
        </p>
      </div>

      <!-- Metric 2: Ediciones & Formatos -->
      <div class="px-3.5 py-3 sm:px-5 sm:py-3.5 border-b lg:border-b-0 lg:border-r border-[#E2DAC8] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5 sm:gap-3">
        <div class="flex items-center gap-2 sm:hidden">
          <div class="w-6 h-6 rounded-md bg-[#F2E4DE] text-[#9E4E36] flex items-center justify-center shrink-0">
            <BookCopy class="w-3.5 h-3.5 stroke-[1.75]" aria-hidden="true" />
          </div>
          <div v-if="isLoading" class="h-6 w-10 bg-[#E8E2D5] rounded animate-pulse"></div>
          <p v-else class="font-serif font-bold text-2xl leading-none text-[#7D3B28] tracking-tight">
            {{ editionsValue }}
          </p>
        </div>

        <div class="flex items-center gap-2 min-w-0">
          <div class="hidden sm:flex w-7 h-7 rounded-lg bg-[#F2E4DE] text-[#9E4E36] items-center justify-center shrink-0">
            <BookCopy class="w-3.5 h-3.5 stroke-[1.75]" aria-hidden="true" />
          </div>
          <span class="text-xs font-semibold text-[#334237] leading-snug">Ediciones y formatos</span>
        </div>

        <div v-if="isLoading" class="hidden sm:block h-7 w-10 bg-[#E8E2D5] rounded animate-pulse shrink-0"></div>
        <p v-else class="hidden sm:block font-serif font-bold text-[26px] leading-none text-[#7D3B28] tracking-tight shrink-0">
          {{ editionsValue }}
        </p>
      </div>

      <!-- Metric 3: Ejemplares en Red -->
      <div class="px-3.5 py-3 sm:px-5 sm:py-3.5 border-r lg:border-r border-[#E2DAC8] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5 sm:gap-3">
        <div class="flex items-center gap-2 sm:hidden">
          <div class="w-6 h-6 rounded-md bg-[#EAE4D7]/70 text-[#2D5A3F] flex items-center justify-center shrink-0">
            <Building2 class="w-3.5 h-3.5 stroke-[1.75]" aria-hidden="true" />
          </div>
          <div v-if="isLoading" class="h-6 w-10 bg-[#E8E2D5] rounded animate-pulse"></div>
          <p v-else class="font-serif font-bold text-2xl leading-none text-[#2D5A3F] tracking-tight">
            {{ totalItemsValue }}
          </p>
        </div>

        <div class="flex items-center gap-2 min-w-0">
          <div class="hidden sm:flex w-7 h-7 rounded-lg bg-[#EAE4D7]/70 text-[#2D5A3F] items-center justify-center shrink-0">
            <Building2 class="w-3.5 h-3.5 stroke-[1.75]" aria-hidden="true" />
          </div>
          <span class="text-xs font-semibold text-[#334237] leading-snug">Ejemplares en red</span>
        </div>

        <div v-if="isLoading" class="hidden sm:block h-7 w-10 bg-[#E8E2D5] rounded animate-pulse shrink-0"></div>
        <p v-else class="hidden sm:block font-serif font-bold text-[26px] leading-none text-[#2D5A3F] tracking-tight shrink-0">
          {{ totalItemsValue }}
        </p>
      </div>

      <!-- Metric 4: Préstamos Intersede -->
      <div class="px-3.5 py-3 sm:px-5 sm:py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1.5 sm:gap-3">
        <div class="flex items-center gap-2 sm:hidden">
          <div
            :class="[
              'w-6 h-6 rounded-md flex items-center justify-center shrink-0 transition-colors',
              inTransitValue > 0 ? 'bg-[#F2E4DE] text-[#9E4E36]' : 'bg-[#EAE4D7]/70 text-[#7D8D81]'
            ]"
          >
            <Truck class="w-3.5 h-3.5 stroke-[1.75]" aria-hidden="true" />
          </div>
          <div v-if="isLoading" class="h-6 w-10 bg-[#E8E2D5] rounded animate-pulse"></div>
          <p
            v-else
            :class="[
              'font-serif font-bold text-2xl leading-none tracking-tight',
              inTransitValue > 0 ? 'text-[#9E4E36]' : 'text-[#152219]'
            ]"
          >
            {{ inTransitValue }}
          </p>
        </div>

        <div class="flex items-center gap-2 min-w-0">
          <div
            :class="[
              'hidden sm:flex w-7 h-7 rounded-lg items-center justify-center shrink-0 transition-colors',
              inTransitValue > 0 ? 'bg-[#F2E4DE] text-[#9E4E36]' : 'bg-[#EAE4D7]/70 text-[#7D8D81]'
            ]"
          >
            <Truck class="w-3.5 h-3.5 stroke-[1.75]" aria-hidden="true" />
          </div>
          <span class="text-xs font-semibold text-[#334237] leading-snug">Préstamos intersede</span>
        </div>

        <div v-if="isLoading" class="hidden sm:block h-7 w-10 bg-[#E8E2D5] rounded animate-pulse shrink-0"></div>
        <p
          v-else
          :class="[
            'hidden sm:block font-serif font-bold text-[26px] leading-none tracking-tight shrink-0',
            inTransitValue > 0 ? 'text-[#9E4E36]' : 'text-[#152219]'
          ]"
        >
          {{ inTransitValue }}
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { BookOpen, BookCopy, Building2, Truck } from 'lucide-vue-next';

const props = defineProps({
  isLoading: { type: Boolean, default: false },
  // Props with primary naming or aliases
  titlesCount: { type: Number, default: undefined },
  editionsCount: { type: Number, default: undefined },
  totalItemsCount: { type: Number, default: undefined },
  inTransitCount: { type: Number, default: undefined },
  branchesCount: { type: Number, default: undefined },

  // Compatibility legacy props
  totalWorks: { type: Number, default: undefined },
  totalManifestations: { type: Number, default: undefined },
  totalItems: { type: Number, default: undefined },
  totalBranches: { type: Number, default: undefined },
  activeIllTransfers: { type: Number, default: undefined }
});

const titlesValue = computed(() => props.titlesCount ?? props.totalWorks ?? 0);
const editionsValue = computed(() => props.editionsCount ?? props.totalManifestations ?? 0);
const totalItemsValue = computed(() => props.totalItemsCount ?? props.totalItems ?? 0);
const inTransitValue = computed(() => props.inTransitCount ?? props.activeIllTransfers ?? 0);
</script>
