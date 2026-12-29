<template>
  <div class="space-y-6 sm:space-y-8">
    <!-- Staff Management Header with StaffNavBar -->
    <StaffNavBar 
      :active-module="activeModule"
      @select-module="handleSelectModule"
    />

    <!-- Module 1: Cataloging (WEMI CRUD - Admin & Cataloger Only) -->
    <section v-if="activeModule === 'cataloging' && canManageCatalog" class="space-y-6">
      <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
        <h3 class="text-base sm:text-lg font-bold font-serif text-[#1C241E]">Módulo de Catalogación Bibliográfica</h3>
        <button @click="$emit('openNewWorkModal')" class="w-full sm:w-auto px-4 py-2.5 sm:py-3 min-h-[44px] rounded-xl bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] font-bold text-xs shadow-xs flex items-center justify-center gap-2">
          <Plus class="w-4 h-4" />
          <span>Registrar Nueva Obra</span>
        </button>
      </div>

      <!-- Desktop View: Table (hidden lg:block) -->
      <div class="hidden lg:block paper-card rounded-xl overflow-hidden border border-[#E3DAC9]">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="border-b border-[#E3DAC9] bg-[#EBE5D8]/60 text-xs font-semibold text-[#4A584E] uppercase tracking-wider">
              <th class="p-4 w-20">ID</th>
              <th class="p-4 min-w-[200px]">Título de la Obra</th>
              <th class="p-4 min-w-[160px]">Autor(es)</th>
              <th class="p-4 w-48 whitespace-nowrap">Disponibles</th>
              <th class="p-4 w-28 text-right whitespace-nowrap">Acciones</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E3DAC9] text-xs text-[#1C241E]">
            <!-- Skeleton Rows when Loading -->
            <template v-if="isLoading">
              <tr v-for="n in 5" :key="'skeleton-' + n" class="animate-pulse">
                <td class="p-4">
                  <div class="h-4 w-10 bg-[#E8E2D5] rounded"></div>
                </td>
                <td class="p-4">
                  <div class="h-4 w-48 bg-[#E8E2D5] rounded mb-1.5"></div>
                  <div class="h-3 w-28 bg-[#EDE7DC] rounded"></div>
                </td>
                <td class="p-4">
                  <div class="h-4 w-32 bg-[#E8E2D5] rounded"></div>
                </td>
                <td class="p-4">
                  <div class="h-6 w-28 bg-[#E8E2D5] rounded-full"></div>
                </td>
                <td class="p-4 text-right">
                  <div class="inline-flex gap-1.5">
                    <div class="w-9 h-9 bg-[#E8E2D5] rounded-lg"></div>
                    <div class="w-9 h-9 bg-[#E8E2D5] rounded-lg"></div>
                  </div>
                </td>
              </tr>
            </template>

            <!-- Actual Rows -->
            <template v-else-if="works.length > 0">
              <tr v-for="work in works" :key="work.id" class="hover:bg-[#F9F6F0] transition-colors">
                <td class="p-4 font-mono font-bold text-[#2D5A3F]">#{{ work.id }}</td>
                <td class="p-4 font-semibold font-serif text-[#1C241E]">{{ work.title }}</td>
                <td class="p-4 text-[#4A584E]">{{ work.author }}</td>
                <td class="p-4 whitespace-nowrap">
                  <div 
                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold whitespace-nowrap shadow-xs"
                    :class="work.availableCount > 0 ? 'bg-[#E9F2EB] text-[#2D5A3F] border border-[#2D5A3F]/20' : 'bg-[#F9EDED] text-[#8C433E] border border-[#8C433E]/20'"
                  >
                    <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="work.availableCount > 0 ? 'bg-[#2D5A3F]' : 'bg-[#8C433E]'"></span>
                    <span>{{ work.availableCount }} {{ work.availableCount === 1 ? 'disponible' : 'disponibles' }}</span>
                  </div>
                </td>
                <td class="p-4 text-right space-x-1.5 whitespace-nowrap">
                  <button
                    @click="$emit('open-wemi-modal', work)"
                    class="p-2.5 min-w-[44px] min-h-[44px] rounded-lg bg-[#E9F2EB] hover:bg-[#2D5A3F] text-[#2D5A3F] hover:text-[#F9F6F0] transition-colors border border-[#2D5A3F]/25 inline-flex items-center justify-center"
                    :aria-label="'Gestionar ediciones y ejemplares de ' + work.title"
                    title="Gestionar ediciones y ejemplares"
                  >
                    <Layers class="w-4 h-4" />
                  </button>
                  <button 
                    @click="$emit('open-edit-modal', work)"
                    class="p-2.5 min-w-[44px] min-h-[44px] rounded-lg bg-[#EBE5D8] hover:bg-[#2D5A3F] text-[#1C241E] hover:text-[#F9F6F0] transition-colors border border-[#E3DAC9] inline-flex items-center justify-center"
                    :aria-label="'Editar obra ' + work.title"
                    title="Editar obra"
                  >
                    <Pencil class="w-4 h-4" />
                  </button>
                  <button 
                    @click="requestDeleteWork(work)"
                    class="p-2.5 min-w-[44px] min-h-[44px] rounded-lg bg-[#F9EDED] hover:bg-[#8C433E] text-[#8C433E] hover:text-[#F9F6F0] transition-colors border border-[#8C433E]/20 inline-flex items-center justify-center"
                    :aria-label="'Eliminar obra ' + work.title"
                    title="Eliminar obra"
                  >
                    <Trash2 class="w-4 h-4" />
                  </button>
                </td>
              </tr>
            </template>

            <!-- Empty State -->
            <tr v-else>
              <td colspan="5" class="p-12 text-center text-[#7D8D81]">
                <BookOpen class="w-10 h-10 mx-auto text-[#7D8D81]/60 stroke-[1.5] mb-2" />
                <p class="font-serif font-bold text-sm text-[#1C241E]">No se encontraron obras registradas</p>
                <p class="text-xs text-[#4A584E] mt-1">Registra una nueva obra para comenzar a construir el catálogo.</p>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Mobile/Tablet View: Table-to-Card Morphing (block lg:hidden) -->
      <div class="block lg:hidden space-y-3">
        <!-- Skeleton Cards when Loading -->
        <template v-if="isLoading">
          <div 
            v-for="n in 3" 
            :key="'mobile-skeleton-' + n"
            class="paper-card p-4 rounded-xl border border-[#E3DAC9] space-y-3 shadow-paper-sm animate-pulse"
          >
            <div class="flex items-center justify-between">
              <div class="h-5 w-12 bg-[#E8E2D5] rounded"></div>
              <div class="h-5 w-24 bg-[#E8E2D5] rounded-full"></div>
            </div>
            <div class="space-y-1.5">
              <div class="h-5 w-3/4 bg-[#E8E2D5] rounded"></div>
              <div class="h-3 w-1/2 bg-[#EDE7DC] rounded"></div>
            </div>
            <div class="pt-2 border-t border-[#E3DAC9] flex gap-2">
              <div class="flex-1 h-10 bg-[#E8E2D5] rounded-xl"></div>
              <div class="flex-1 h-10 bg-[#E8E2D5] rounded-xl"></div>
            </div>
          </div>
        </template>

        <!-- Actual Mobile Cards -->
        <template v-else-if="works.length > 0">
          <div 
            v-for="work in works" 
            :key="'mobile-' + work.id"
            class="paper-card p-4 rounded-xl border border-[#E3DAC9] space-y-3 shadow-paper-sm"
          >
            <div class="flex items-center justify-between gap-2">
              <span class="font-mono text-xs font-bold text-[#2D5A3F] bg-[#E9F2EB] px-2.5 py-0.5 rounded-md border border-[#2D5A3F]/20">
                #{{ work.id }}
              </span>
              <div 
                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap"
                :class="work.availableCount > 0 ? 'bg-[#E9F2EB] text-[#2D5A3F] border border-[#2D5A3F]/20' : 'bg-[#F9EDED] text-[#8C433E] border border-[#8C433E]/20'"
              >
                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="work.availableCount > 0 ? 'bg-[#2D5A3F]' : 'bg-[#8C433E]'"></span>
                <span>{{ work.availableCount }} {{ work.availableCount === 1 ? 'disponible' : 'disponibles' }}</span>
              </div>
            </div>

            <div>
              <h4 class="font-serif font-bold text-base text-[#1C241E] leading-snug">
                {{ work.title }}
              </h4>
              <p class="text-xs text-[#4A584E] font-medium mt-0.5">
                por <span class="text-[#1C241E] font-bold">{{ work.author }}</span>
              </p>
            </div>

            <div class="pt-2 border-t border-[#E3DAC9] flex items-center justify-end gap-2">
              <button
                @click="$emit('open-wemi-modal', work)"
                class="py-2.5 px-3 min-h-[44px] rounded-xl bg-[#E9F2EB] hover:bg-[#2D5A3F] text-[#2D5A3F] hover:text-[#F9F6F0] font-semibold text-xs transition-colors border border-[#2D5A3F]/25 flex items-center justify-center gap-1.5"
                :aria-label="'Gestionar ediciones y ejemplares de ' + work.title"
              >
                <Layers class="w-4 h-4 shrink-0" />
                <span>Ediciones</span>
              </button>
              <button 
                @click="$emit('open-edit-modal', work)"
                class="flex-1 py-2.5 px-3 min-h-[44px] rounded-xl bg-[#EBE5D8] hover:bg-[#2D5A3F] text-[#1C241E] hover:text-[#F9F6F0] font-semibold text-xs transition-colors border border-[#E3DAC9] flex items-center justify-center gap-1.5"
              >
                <Pencil class="w-4 h-4" />
                <span>Editar</span>
              </button>
              <button 
                @click="requestDeleteWork(work)"
                class="flex-1 py-2.5 px-3 min-h-[44px] rounded-xl bg-[#F9EDED] hover:bg-[#8C433E] text-[#8C433E] hover:text-[#F9F6F0] font-semibold text-xs transition-colors border border-[#8C433E]/20 flex items-center justify-center gap-1.5"
              >
                <Trash2 class="w-4 h-4" />
                <span>Eliminar</span>
              </button>
            </div>
          </div>
        </template>

        <!-- Empty State Mobile -->
        <div v-else class="paper-card p-6 sm:p-8 rounded-xl border border-[#E3DAC9] text-center text-[#7D8D81]">
          <BookOpen class="w-10 h-10 mx-auto text-[#7D8D81]/60 stroke-[1.5] mb-2" />
          <p class="font-serif font-bold text-sm text-[#1C241E]">No se encontraron obras registradas</p>
          <p class="text-xs text-[#4A584E] mt-1">Registra una nueva obra para comenzar a construir el catálogo.</p>
        </div>
      </div>
    </section>

    <!-- Module 2: Circulation (Loans/Returns - Admin, Librarian & Network Librarian) -->
    <section v-else-if="activeModule === 'circulation' && canOperateCirculation" class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 font-sans">
      <!-- Card: Préstamo Físico -->
      <div class="paper-card p-4 sm:p-6 rounded-2xl border border-[#E3DAC9] space-y-4 shadow-xs">
        <h3 class="text-base font-bold font-serif text-[#1C241E] flex items-center gap-2">
          <ArrowUpRight class="w-4 h-4 text-[#2D5A3F] shrink-0" />
          <span>Registrar Préstamo Físico</span>
        </h3>
        <p class="text-xs text-[#4A584E] leading-relaxed">Escanea o ingresa el código de barras del ejemplar y el DNI o correo electrónico del lector.</p>

        <form novalidate @submit.prevent="submitLoan" class="space-y-4 pt-1 sm:pt-2">
          <div class="space-y-1.5">
            <label for="loan-barcode" class="block text-xs font-semibold text-[#1C241E]">Código de barras del ejemplar *</label>
            <input 
              id="loan-barcode"
              :value="loanForm.barcode" 
              @input="loanForm.barcode = sanitizeString($event.target.value); loanTouched.barcode = true"
              @blur="loanTouched.barcode = true"
              type="text" 
              aria-required="true"
              :aria-invalid="!!(loanErrors.barcode && loanTouched.barcode)"
              :aria-describedby="loanErrors.barcode && loanTouched.barcode ? 'loan-barcode-error' : undefined"
              placeholder="Ej. CAS-N1" 
              :class="[
                'w-full px-3.5 py-2.5 sm:px-4 sm:py-3 rounded-xl bg-[#FBF9F4] border text-[#1C241E] text-sm sm:text-xs font-mono transition-all focus:outline-none placeholder:text-[#7D8D81] placeholder:font-sans placeholder:text-xs',
                loanErrors.barcode && loanTouched.barcode 
                  ? 'border-[#8C433E] focus:ring-2 focus:ring-[#8C433E]/20' 
                  : 'border-[#E2DCCF] focus:ring-2 focus:ring-[#2D5A3F]/20 focus:border-[#2D5A3F]'
              ]"
            />
            <span v-if="loanErrors.barcode && loanTouched.barcode" id="loan-barcode-error" role="alert" class="text-[#8C433E] text-[11px] font-medium block animate-in fade-in duration-150">
              {{ loanErrors.barcode }}
            </span>
          </div>

          <div class="space-y-1.5">
            <label for="loan-borrower-identifier" class="block text-xs font-semibold text-[#1C241E]">DNI o correo electrónico del lector *</label>
            <input 
              id="loan-borrower-identifier"
              :value="loanForm.borrowerIdentifier" 
              @input="loanForm.borrowerIdentifier = sanitizeString($event.target.value); loanTouched.borrowerIdentifier = true"
              @blur="loanTouched.borrowerIdentifier = true"
              type="text" 
              autocomplete="off"
              aria-required="true"
              :aria-invalid="!!(loanErrors.borrowerIdentifier && loanTouched.borrowerIdentifier)"
              :aria-describedby="loanErrors.borrowerIdentifier && loanTouched.borrowerIdentifier ? 'loan-borrower-identifier-error' : undefined"
              placeholder="Ej. 00600700 o reader@folium.org" 
              :class="[
                'w-full px-3.5 py-2.5 sm:px-4 sm:py-3 rounded-xl bg-[#FBF9F4] border text-[#1C241E] text-sm sm:text-xs font-mono transition-all focus:outline-none placeholder:text-[#7D8D81] placeholder:font-sans placeholder:text-xs',
                loanErrors.borrowerIdentifier && loanTouched.borrowerIdentifier 
                  ? 'border-[#8C433E] focus:ring-2 focus:ring-[#8C433E]/20' 
                  : 'border-[#E2DCCF] focus:ring-2 focus:ring-[#2D5A3F]/20 focus:border-[#2D5A3F]'
              ]"
            />
            <span v-if="loanErrors.borrowerIdentifier && loanTouched.borrowerIdentifier" id="loan-borrower-identifier-error" role="alert" class="text-[#8C433E] text-[11px] font-medium block animate-in fade-in duration-150">
              {{ loanErrors.borrowerIdentifier }}
            </span>
          </div>

          <button 
            type="submit" 
            :disabled="!isLoanValid || isSubmittingLoan"
            class="w-full py-2.5 sm:py-3 min-h-[44px] bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] font-semibold text-xs rounded-xl shadow-xs transition-all disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
          >
            <span v-if="isSubmittingLoan" class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
            <span>Procesar Préstamo</span>
          </button>
        </form>
      </div>

      <!-- Card: Devoluciones -->
      <div class="paper-card p-4 sm:p-6 rounded-2xl border border-[#E3DAC9] space-y-4 shadow-xs">
        <h3 class="text-base font-bold font-serif text-[#1C241E] flex items-center gap-2">
          <ArrowDownLeft class="w-4 h-4 text-[#C27D38] shrink-0" />
          <span>Recepción de Devoluciones</span>
        </h3>
        <p class="text-xs text-[#4A584E] leading-relaxed">Registra el retorno del ejemplar; si pertenece a otra sede se iniciará su repatriación automática.</p>

        <form novalidate @submit.prevent="submitReturn" class="space-y-4 pt-1 sm:pt-2">
          <div class="space-y-1.5">
            <label for="return-barcode" class="block text-xs font-semibold text-[#1C241E]">Código de barras a devolver *</label>
            <input 
              id="return-barcode"
              :value="returnForm.barcode" 
              @input="returnForm.barcode = sanitizeString($event.target.value); returnTouched.barcode = true"
              @blur="returnTouched.barcode = true"
              type="text" 
              aria-required="true"
              :aria-invalid="!!(returnErrors.barcode && returnTouched.barcode)"
              :aria-describedby="returnErrors.barcode && returnTouched.barcode ? 'return-barcode-error' : undefined"
              placeholder="Ej. CAS-N1" 
              :class="[
                'w-full px-3.5 py-2.5 sm:px-4 sm:py-3 rounded-xl bg-[#FBF9F4] border text-[#1C241E] text-sm sm:text-xs font-mono transition-all focus:outline-none placeholder:text-[#7D8D81] placeholder:font-sans placeholder:text-xs',
                returnErrors.barcode && returnTouched.barcode 
                  ? 'border-[#8C433E] focus:ring-2 focus:ring-[#8C433E]/20' 
                  : 'border-[#E2DCCF] focus:ring-2 focus:ring-[#2D5A3F]/20 focus:border-[#2D5A3F]'
              ]"
            />
            <span v-if="returnErrors.barcode && returnTouched.barcode" id="return-barcode-error" role="alert" class="text-[#8C433E] text-[11px] font-medium block animate-in fade-in duration-150">
              {{ returnErrors.barcode }}
            </span>
          </div>

          <button 
            type="submit" 
            :disabled="!isReturnValid || isSubmittingReturn"
            class="w-full py-2.5 sm:py-3 min-h-[44px] bg-[#EBE5D8] hover:bg-[#E3DAC9] text-[#1C241E] font-semibold text-xs rounded-xl border border-[#E3DAC9] transition-all disabled:opacity-50 disabled:cursor-not-allowed flex items-center justify-center gap-2"
          >
            <span v-if="isSubmittingReturn" class="w-4 h-4 border-2 border-[#1C241E] border-t-transparent rounded-full animate-spin"></span>
            <span>Confirmar Devolución</span>
          </button>
        </form>
      </div>
    </section>

    <!-- Module 3: Interlibrary Transfers (Admin, Network Librarian & Branch Librarian) -->
    <section v-else-if="activeModule === 'transfers' && canManageTransfers">
      <TransfersManagementView @transfer-received="$emit('transfer-received')" />
    </section>

    <!-- Module 3B: Reservations Queue (Admin, Network Librarian & Branch Librarian) -->
    <section v-else-if="activeModule === 'reservations' && canManageTransfers">
      <ReservationsManagementView @reservation-updated="$emit('transfer-received')" />
    </section>

    <!-- Module 4: Network Branches Management (Admin Only) -->
    <section v-else-if="activeModule === 'branches' && canManageAdmin">
      <BranchesManagementView />
    </section>

    <!-- Module 5: Users and Permissions Management (Admin Only) -->
    <section v-else-if="activeModule === 'users' && canManageAdmin">
      <UsersManagementView />
    </section>

    <!-- Fallback: Unauthorized Role/Module Access -->
    <Forbidden403 v-else />

    <!-- Confirm Modal for Work Deletion -->
    <ConfirmModal 
      :is-open="isConfirmDeleteOpen"
      title="¿Eliminar obra del catálogo?"
      :message="`¿Estás seguro de que deseas eliminar la obra '${workToDelete?.title}'? Esta acción eliminará permanentemente los metadatos bibliográficos.`"
      confirm-label="Eliminar Obra"
      cancel-label="Cancelar"
      :is-destructive="true"
      @confirm="handleConfirmDeleteWork"
      @cancel="isConfirmDeleteOpen = false"
    />
  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Plus, ArrowUpRight, ArrowDownLeft, Pencil, Trash2, BookOpen, Layers } from 'lucide-vue-next';
import StaffNavBar from '../components/StaffNavBar.vue';
import BranchesManagementView from './BranchesManagementView.vue';
import UsersManagementView from './UsersManagementView.vue';
import TransfersManagementView from './TransfersManagementView.vue';
import ReservationsManagementView from './ReservationsManagementView.vue';
import Forbidden403 from './Forbidden403.vue';
import ConfirmModal from '../components/ConfirmModal.vue';
import { useAuth } from '../composables/useAuth';

const props = defineProps({
  works: { type: Array, default: () => [] },
  isLoading: { type: Boolean, default: false }
});

const emit = defineEmits(['openNewWorkModal', 'open-edit-modal', 'open-wemi-modal', 'delete-work', 'processLoan', 'processReturn', 'transfer-received']);

const route = useRoute();
const router = useRouter();
const { canAccess } = useAuth();

const canManageCatalog = computed(() => canAccess(['admin', 'cataloger']));
const canOperateCirculation = computed(() => canAccess(['admin', 'librarian', 'network_librarian']));
const canManageTransfers = computed(() => canAccess(['admin', 'network_librarian', 'librarian']));
const canManageAdmin = computed(() => canAccess(['admin']));

const canAccessModule = (mod) => {
  if (mod === 'cataloging') return canManageCatalog.value;
  if (mod === 'circulation') return canOperateCirculation.value;
  if (mod === 'transfers' || mod === 'reservations') return canManageTransfers.value;
  if (mod === 'branches' || mod === 'users') return canManageAdmin.value;
  return false;
};

const resolveDefaultModule = () => {
  if (canOperateCirculation.value) return 'circulation';
  if (canManageCatalog.value) return 'cataloging';
  if (canManageTransfers.value) return 'transfers';
  if (canManageAdmin.value) return 'branches';
  return 'forbidden';
};

const activeModule = ref(resolveDefaultModule());

const isConfirmDeleteOpen = ref(false);
const workToDelete = ref(null);

const isSubmittingLoan = ref(false);
const isSubmittingReturn = ref(false);

const sanitizeString = (val) => {
  if (val === null || val === undefined || val === 'null' || val === 'undefined') return '';
  return String(val);
};

const requestDeleteWork = (work) => {
  if (!canManageCatalog.value) return;
  workToDelete.value = work;
  isConfirmDeleteOpen.value = true;
};

const handleConfirmDeleteWork = () => {
  if (!canManageCatalog.value || !workToDelete.value) return;
  emit('delete-work', workToDelete.value.id);
  isConfirmDeleteOpen.value = false;
  workToDelete.value = null;
};

const syncModuleFromRoute = () => {
  let requested = resolveDefaultModule();
  if (route.path === '/admin/branches') {
    requested = 'branches';
  } else if (route.path === '/admin/users') {
    requested = 'users';
  } else if (route.path === '/transfers') {
    requested = 'transfers';
  } else if (route.path === '/reservations') {
    requested = 'reservations';
  } else if (route.path === '/catalog/manage' || route.path === '/catalog') {
    requested = 'cataloging';
  } else if (route.path === '/circulation') {
    requested = 'circulation';
  } else if (route.path === '/staff') {
    requested = resolveDefaultModule();
  }

  activeModule.value = canAccessModule(requested) ? requested : 'forbidden';
};

onMounted(() => {
  syncModuleFromRoute();
});

watch([() => route.path, canManageCatalog, canOperateCirculation, canManageTransfers, canManageAdmin], () => {
  syncModuleFromRoute();
});

const handleSelectModule = (mod) => {
  if (!canAccessModule(mod)) {
    activeModule.value = 'forbidden';
    void router.push('/403');
    return;
  }
  activeModule.value = mod;
  if (mod === 'branches') {
    void router.push('/admin/branches');
  } else if (mod === 'users') {
    void router.push('/admin/users');
  } else if (mod === 'transfers') {
    void router.push('/transfers');
  } else if (mod === 'reservations') {
    void router.push('/reservations');
  } else if (mod === 'cataloging') {
    void router.push('/catalog/manage');
  } else if (mod === 'circulation') {
    void router.push('/circulation');
  }
};

const loanForm = ref({
  barcode: '',
  borrowerIdentifier: ''
});

const loanTouched = reactive({
  barcode: false,
  borrowerIdentifier: false
});

watch(() => loanForm.value.barcode, (newVal) => {
  const clean = sanitizeString(newVal);
  if (clean !== newVal) {
    loanForm.value.barcode = clean;
  }
});

watch(() => loanForm.value.borrowerIdentifier, (newVal) => {
  const clean = sanitizeString(newVal);
  if (clean !== newVal) {
    loanForm.value.borrowerIdentifier = clean;
  }
});

const isValidEmail = (value) => {
  const atIndex = value.indexOf('@');
  if (atIndex <= 0 || value.indexOf('@', atIndex + 1) !== -1 || /\s/.test(value)) {
    return false;
  }
  const domain = value.slice(atIndex + 1);
  const dotIndex = domain.indexOf('.');
  return dotIndex > 0 && dotIndex < domain.length - 1;
};

const loanErrors = computed(() => {
  const errs = {};
  const cleanBarcode = sanitizeString(loanForm.value.barcode).trim();
  const cleanIdentifier = sanitizeString(loanForm.value.borrowerIdentifier).trim();
  if (!cleanBarcode) {
    errs.barcode = 'El código de barras del ejemplar es requerido.';
  }
  if (!cleanIdentifier) {
    errs.borrowerIdentifier = 'El DNI o correo electrónico del lector es requerido.';
  } else if (cleanIdentifier.includes('@')) {
    if (!isValidEmail(cleanIdentifier)) {
      errs.borrowerIdentifier = 'Ingresa un correo electrónico válido (ej. reader@folium.org).';
    }
  } else if (!/^[A-Za-z0-9-]{4,20}$/.test(cleanIdentifier)) {
    errs.borrowerIdentifier = 'Ingresa un DNI válido (4 a 20 caracteres sin espacios) o un correo electrónico.';
  }
  return errs;
});

const isLoanValid = computed(() => Object.keys(loanErrors.value).length === 0);

const returnForm = ref({
  barcode: ''
});

const returnTouched = reactive({
  barcode: false
});

watch(() => returnForm.value.barcode, (newVal) => {
  const clean = sanitizeString(newVal);
  if (clean !== newVal) {
    returnForm.value.barcode = clean;
  }
});

const returnErrors = computed(() => {
  const errs = {};
  const cleanBarcode = sanitizeString(returnForm.value.barcode).trim();
  if (!cleanBarcode) {
    errs.barcode = 'El código de barras a devolver es requerido.';
  }
  return errs;
});

const isReturnValid = computed(() => Object.keys(returnErrors.value).length === 0);

const submitLoan = () => {
  loanTouched.barcode = true;
  loanTouched.borrowerIdentifier = true;

  if (!isLoanValid.value || isSubmittingLoan.value) return;

  isSubmittingLoan.value = true;
  let doneCalled = false;
  const finish = () => {
    if (doneCalled) return;
    doneCalled = true;
    isSubmittingLoan.value = false;
  };

  emit('processLoan', {
    barcode: sanitizeString(loanForm.value.barcode).trim(),
    borrowerIdentifier: sanitizeString(loanForm.value.borrowerIdentifier).trim(),
    onSuccess: () => {
      loanForm.value = { barcode: '', borrowerIdentifier: '' };
      loanTouched.barcode = false;
      loanTouched.borrowerIdentifier = false;
    },
    onDone: finish
  });
};

const submitReturn = () => {
  returnTouched.barcode = true;

  if (!isReturnValid.value || isSubmittingReturn.value) return;

  isSubmittingReturn.value = true;
  let doneCalled = false;
  const finish = () => {
    if (doneCalled) return;
    doneCalled = true;
    isSubmittingReturn.value = false;
  };

  emit('processReturn', {
    barcode: sanitizeString(returnForm.value.barcode).trim(),
    onSuccess: () => {
      returnForm.value = { barcode: '' };
      returnTouched.barcode = false;
    },
    onDone: finish
  });
};
</script>
