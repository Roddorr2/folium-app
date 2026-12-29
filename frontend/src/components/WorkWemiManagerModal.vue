<template>
  <Teleport to="body">
    <div
      v-if="isOpen"
      ref="modalRef"
      class="fixed inset-0 z-50 flex items-end md:items-center justify-center p-0 sm:p-4 md:p-6 overflow-hidden bg-[#1C241E]/65 backdrop-blur-sm"
      role="dialog"
      aria-modal="true"
      aria-labelledby="wemi-manager-title"
      tabindex="-1"
    >
      <div class="bg-[#F9F6F0] rounded-t-2xl md:rounded-2xl max-w-4xl w-full max-h-[92dvh] md:max-h-[88vh] flex flex-col border-t-2 md:border border-[#E3DAC9] shadow-2xl overflow-hidden">
        <!-- Top Accent -->
        <div class="h-2 bg-[#2D5A3F] w-full shrink-0"></div>

        <!-- Header -->
        <div class="p-4 sm:p-6 pb-4 border-b border-[#E3DAC9] flex items-start justify-between gap-4 bg-[#F3EFE6] shrink-0">
          <div class="flex items-center gap-3.5 min-w-0">
            <div class="w-11 h-11 rounded-xl bg-[#2D5A3F] text-[#F9F6F0] flex items-center justify-center shadow-sm shrink-0">
              <Layers class="w-5 h-5 stroke-[1.75]" />
            </div>
            <div class="min-w-0">
              <h3 id="wemi-manager-title" class="text-lg sm:text-2xl font-bold font-serif text-[#1C241E] truncate">
                Ediciones y Ejemplares
              </h3>
              <p class="text-xs text-[#4A584E] font-sans font-medium truncate">
                {{ detailWork?.title || work?.title || 'Obra seleccionada' }}
              </p>
            </div>
          </div>

          <button
            type="button"
            @click="$emit('close')"
            class="p-2.5 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-lg text-[#7D8D81] hover:text-[#1C241E] hover:bg-[#EAE4D7] transition-all"
            aria-label="Cerrar gestor de ediciones y ejemplares"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Body -->
        <div class="p-4 sm:p-6 overflow-y-auto space-y-6 text-xs text-[#1C241E] font-sans flex-1">
          <!-- Loading State -->
          <div v-if="isLoading" class="space-y-3 animate-pulse">
            <div class="h-24 bg-[#EBE5D8] rounded-xl"></div>
            <div class="h-32 bg-[#EBE5D8] rounded-xl"></div>
          </div>

          <template v-else-if="detailWork">
            <!-- Top Action Bar: Add Expression -->
            <div class="flex flex-wrap items-center justify-between gap-3">
              <p class="text-xs text-[#4A584E]">
                Organiza traducciones o revisiones, formatos/ISBN y registra ejemplares individuales o por lote con código secuencial automático.
              </p>
              <button
                type="button"
                @click="toggleExpressionForm"
                class="px-4 py-2.5 min-h-[40px] rounded-xl bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] font-bold text-xs shadow-xs flex items-center gap-1.5 transition-colors"
              >
                <Plus class="w-4 h-4" />
                <span>{{ showExpressionForm ? 'Ocultar Formulario' : 'Nueva Expresión / Idioma' }}</span>
              </button>
            </div>

            <!-- Inline Create Expression Form -->
            <form
              v-if="showExpressionForm"
              novalidate
              @submit.prevent="submitExpression"
              class="p-4 rounded-xl bg-[#F3EFE6] border border-[#2D5A3F]/30 space-y-3"
            >
              <h4 class="font-bold text-xs uppercase tracking-wider text-[#2D5A3F]">Registrar Nueva Expresión</h4>
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="space-y-1">
                  <label for="expr-lang" class="block font-semibold text-xs">Idioma *</label>
                  <select
                    id="expr-lang"
                    v-model="exprForm.language_id"
                    @blur="exprTouched.language_id = true"
                    class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs"
                  >
                    <option :value="null">-- Seleccionar idioma --</option>
                    <option v-for="lang in languages" :key="lang.id" :value="lang.id">
                      {{ lang.nativeName }} ({{ lang.name }})
                    </option>
                  </select>
                  <span v-if="exprTouched.language_id && exprErrors.language_id" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
                    {{ exprErrors.language_id }}
                  </span>
                </div>

                <div class="space-y-1">
                  <label for="expr-type" class="block font-semibold text-xs">Tipo</label>
                  <input
                    id="expr-type"
                    v-model="exprForm.type"
                    type="text"
                    placeholder="Ej. Texto Impreso, Traducción"
                    class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs"
                  />
                </div>

                <div class="space-y-1">
                  <label for="expr-year" class="block font-semibold text-xs">Año de revisión</label>
                  <input
                    id="expr-year"
                    v-model="exprForm.revision_year"
                    type="number"
                    placeholder="Ej. 2024"
                    class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs font-mono"
                  />
                </div>
              </div>

              <div class="space-y-1">
                <label for="expr-desc" class="block font-semibold text-xs">Descripción (opcional)</label>
                <input
                  id="expr-desc"
                  v-model="exprForm.description"
                  type="text"
                  placeholder="Ej. Edición crítica anotada en inglés"
                  class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs"
                />
              </div>

              <div class="flex justify-end gap-2">
                <button
                  type="button"
                  @click="showExpressionForm = false"
                  class="px-3.5 py-2 rounded-lg bg-[#EBE5D8] text-[#1C241E] font-semibold text-xs"
                >
                  Cancelar
                </button>
                <button
                  type="submit"
                  :disabled="isSubmitting || Object.keys(exprErrors).length > 0"
                  class="px-4 py-2 rounded-lg bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] font-bold text-xs disabled:opacity-50"
                >
                  Guardar Expresión
                </button>
              </div>
            </form>

            <!-- Expressions Tree -->
            <div v-if="(detailWork.expressions || []).length === 0" class="p-8 rounded-xl bg-[#F3EFE6] border border-[#E3DAC9] text-center text-[#6E7B72]">
              Esta obra aún no tiene expresiones ni ediciones registradas. Crea la primera expresión arriba.
            </div>

            <div v-else class="space-y-5">
              <div
                v-for="expr in detailWork.expressions"
                :key="expr.id"
                class="rounded-2xl border border-[#DFD6C4] bg-[#F3EFE6]/70 overflow-hidden"
              >
                <!-- Expression Header -->
                <div class="p-4 bg-[#EBE5D8]/80 border-b border-[#DFD6C4] flex flex-wrap items-center justify-between gap-2">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2.5 py-1 rounded-md bg-[#2D5A3F] text-[#F9F6F0] font-bold text-[11px]">
                      {{ expr.language?.nativeName || 'Idioma' }}
                    </span>
                    <span class="font-serif font-bold text-sm text-[#1C241E]">
                      {{ expr.type || 'Texto Impreso' }}
                    </span>
                    <span v-if="expr.revisionYear" class="font-mono text-[11px] text-[#4A584E]">
                      ({{ expr.revisionYear }})
                    </span>
                    <span v-if="expr.description" class="text-[11px] text-[#6E7B72] italic">
                      — {{ expr.description }}
                    </span>
                  </div>

                  <div class="flex items-center gap-2">
                    <button
                      type="button"
                      @click="openManifestationForm(expr.id)"
                      class="px-3 py-1.5 rounded-lg bg-[#F9F6F0] hover:bg-[#E9F2EB] text-[#2D5A3F] border border-[#2D5A3F]/30 font-semibold text-[11px] flex items-center gap-1"
                    >
                      <Plus class="w-3.5 h-3.5" />
                      <span>Nueva Edición</span>
                    </button>
                    <button
                      type="button"
                      @click="requestDelete('expression', expr, `${expr.language?.nativeName || 'Expresión'} (${expr.type || 'Texto'})`)"
                      class="p-1.5 rounded-lg bg-[#F9EDED] hover:bg-[#8C433E] text-[#8C433E] hover:text-[#F9F6F0] border border-[#8C433E]/20 transition-colors"
                      :aria-label="'Eliminar expresión ' + (expr.language?.nativeName || '')"
                      title="Eliminar expresión"
                    >
                      <Trash2 class="w-3.5 h-3.5" />
                    </button>
                  </div>
                </div>

                <!-- Inline Create Manifestation Form -->
                <form
                  v-if="activeManifestationExprId === expr.id"
                  novalidate
                  @submit.prevent="submitManifestation(expr.id)"
                  class="p-4 bg-[#FAF7F0] border-b border-[#E3DAC9] space-y-3"
                >
                  <h5 class="font-bold text-[11px] uppercase tracking-wider text-[#9E4E36]">Nueva Edición / Formato</h5>
                  <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div class="space-y-1">
                      <label :for="'manif-format-' + expr.id" class="block font-semibold text-xs">Formato *</label>
                      <input
                        :id="'manif-format-' + expr.id"
                        v-model="manifForm.format"
                        @blur="manifTouched.format = true"
                        @input="manifTouched.format = true"
                        type="text"
                        placeholder="Ej. Tapa Dura, Bolsillo"
                        :class="[
                          'w-full p-2.5 rounded-lg bg-[#FBF9F4] border text-xs',
                          manifTouched.format && manifErrors.format ? 'border-[#8C433E]' : 'border-[#E2DCCF]'
                        ]"
                      />
                      <span v-if="manifTouched.format && manifErrors.format" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
                        {{ manifErrors.format }}
                      </span>
                    </div>

                    <div class="space-y-1">
                      <label :for="'manif-isbn-' + expr.id" class="block font-semibold text-xs">ISBN</label>
                      <input
                        :id="'manif-isbn-' + expr.id"
                        v-model="manifForm.isbn"
                        type="text"
                        placeholder="978-84-376-0494-7"
                        class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs font-mono"
                      />
                    </div>

                    <div class="space-y-1">
                      <label :for="'manif-pub-' + expr.id" class="block font-semibold text-xs">Editorial</label>
                      <input
                        :id="'manif-pub-' + expr.id"
                        v-model="manifForm.publisher"
                        type="text"
                        placeholder="Ej. Cátedra"
                        class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs"
                      />
                    </div>

                    <div class="space-y-1">
                      <label :for="'manif-year-' + expr.id" class="block font-semibold text-xs">Año</label>
                      <input
                        :id="'manif-year-' + expr.id"
                        v-model="manifForm.publication_year"
                        type="number"
                        placeholder="2024"
                        class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs font-mono"
                      />
                    </div>
                  </div>

                  <div class="flex justify-end gap-2">
                    <button type="button" @click="activeManifestationExprId = null" class="px-3 py-1.5 rounded-lg bg-[#EBE5D8] text-xs font-semibold">
                      Cancelar
                    </button>
                    <button
                      type="submit"
                      :disabled="isSubmitting || Object.keys(manifErrors).length > 0"
                      class="px-4 py-1.5 rounded-lg bg-[#9E4E36] hover:bg-[#7D3B28] text-[#F9F6F0] text-xs font-bold disabled:opacity-50"
                    >
                      Guardar Edición
                    </button>
                  </div>
                </form>

                <!-- Manifestations List -->
                <div class="p-4 space-y-4">
                  <div v-if="(expr.manifestations || []).length === 0" class="text-xs text-[#6E7B72] italic">
                    Sin ediciones registradas en esta expresión.
                  </div>

                  <div
                    v-for="manif in expr.manifestations"
                    :key="manif.id"
                    class="rounded-xl bg-[#FAF7F0] border border-[#E3DAC9] p-4 space-y-3"
                  >
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 border-b border-[#E3DAC9]">
                      <div class="space-y-0.5">
                        <div class="flex flex-wrap items-center gap-2">
                          <span class="font-bold font-serif text-sm text-[#1C241E]">{{ manif.format }}</span>
                          <span v-if="manif.isbn" class="font-mono text-[11px] bg-[#F2E4DE] text-[#7D3B28] px-2 py-0.5 rounded border border-[#C47055]/30">
                            ISBN {{ manif.isbn }}
                          </span>
                        </div>
                        <p class="text-[11px] text-[#6E7B72]">
                          {{ manif.publisher || 'Editorial estándar' }}
                          <span v-if="manif.publicationYear"> · {{ manif.publicationYear }}</span>
                          · {{ (manif.items || []).length }} {{ (manif.items || []).length === 1 ? 'ejemplar' : 'ejemplares' }}
                        </p>
                      </div>

                      <div class="flex flex-wrap items-center gap-1.5">
                        <button
                          type="button"
                          @click="openItemForm(manif.id, 'single')"
                          class="px-2.5 py-1.5 rounded-lg bg-[#E9F2EB] hover:bg-[#D7E9DC] text-[#2D5A3F] border border-[#2D5A3F]/30 font-semibold text-[11px] flex items-center gap-1"
                        >
                          <Plus class="w-3.5 h-3.5" />
                          <span>Ejemplar</span>
                        </button>
                        <button
                          type="button"
                          @click="openItemForm(manif.id, 'batch')"
                          class="px-2.5 py-1.5 rounded-lg bg-[#F2E4DE] hover:bg-[#E7D3CA] text-[#7D3B28] border border-[#C47055]/40 font-bold text-[11px] flex items-center gap-1"
                        >
                          <PackagePlus class="w-3.5 h-3.5" />
                          <span>Alta Masiva (Lote)</span>
                        </button>
                        <button
                          type="button"
                          @click="requestDelete('manifestation', manif, manif.format)"
                          class="p-1.5 rounded-lg bg-[#F9EDED] hover:bg-[#8C433E] text-[#8C433E] hover:text-[#F9F6F0] border border-[#8C433E]/20 transition-colors"
                          :aria-label="'Eliminar edición ' + manif.format"
                          title="Eliminar edición"
                        >
                          <Trash2 class="w-3.5 h-3.5" />
                        </button>
                      </div>
                    </div>

                    <!-- Inline Single / Batch Item Form -->
                    <form
                      v-if="activeItemManifId === manif.id"
                      novalidate
                      @submit.prevent="submitItemForm(manif.id)"
                      class="p-3.5 rounded-xl bg-[#E9F2EB]/70 border border-[#2D5A3F]/30 space-y-3"
                    >
                      <h6 class="font-bold text-[11px] uppercase tracking-wider text-[#2D5A3F]">
                        {{ itemFormMode === 'batch' ? 'Alta Masiva de Ejemplares (Códigos Secuenciales)' : 'Registrar Ejemplar Individual' }}
                      </h6>

                      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div class="space-y-1">
                          <label :for="'item-branch-' + manif.id" class="block font-semibold text-xs">Sede Física *</label>
                          <select
                            :id="'item-branch-' + manif.id"
                            v-model="itemForm.branch_id"
                            @blur="itemTouched.branch_id = true"
                            @change="itemTouched.branch_id = true"
                            :class="[
                              'w-full p-2.5 rounded-lg bg-[#FBF9F4] border text-xs',
                              itemTouched.branch_id && itemErrors.branch_id ? 'border-[#8C433E]' : 'border-[#E2DCCF]'
                            ]"
                          >
                            <option :value="null">-- Seleccionar sede --</option>
                            <option v-for="branch in branches" :key="branch.id" :value="branch.id">
                              {{ branch.name }}
                            </option>
                          </select>
                          <span v-if="itemTouched.branch_id && itemErrors.branch_id" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
                            {{ itemErrors.branch_id }}
                          </span>
                        </div>

                        <div v-if="itemFormMode === 'batch'" class="space-y-1">
                          <label :for="'item-qty-' + manif.id" class="block font-semibold text-xs">Cantidad (1–50) *</label>
                          <input
                            :id="'item-qty-' + manif.id"
                            v-model.number="itemForm.quantity"
                            @blur="itemTouched.quantity = true"
                            @input="itemTouched.quantity = true"
                            type="number"
                            min="1"
                            max="50"
                            :class="[
                              'w-full p-2.5 rounded-lg bg-[#FBF9F4] border text-xs font-mono',
                              itemTouched.quantity && itemErrors.quantity ? 'border-[#8C433E]' : 'border-[#E2DCCF]'
                            ]"
                          />
                          <span v-if="itemTouched.quantity && itemErrors.quantity" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
                            {{ itemErrors.quantity }}
                          </span>
                        </div>

                        <div v-else class="space-y-1">
                          <label :for="'item-barcode-' + manif.id" class="block font-semibold text-xs">Código de Barras (opcional)</label>
                          <input
                            :id="'item-barcode-' + manif.id"
                            v-model="itemForm.barcode"
                            type="text"
                            placeholder="Vacío = automático secuencial"
                            class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs font-mono"
                          />
                        </div>

                        <div class="space-y-1">
                          <label :for="'item-shelf-' + manif.id" class="block font-semibold text-xs">Estante / Ubicación</label>
                          <input
                            :id="'item-shelf-' + manif.id"
                            v-model="itemForm.shelf_location"
                            type="text"
                            placeholder="Ej. ESTANTE-A10"
                            class="w-full p-2.5 rounded-lg bg-[#FBF9F4] border border-[#E2DCCF] text-xs font-mono"
                          />
                        </div>
                      </div>

                      <div class="flex justify-end gap-2">
                        <button type="button" @click="activeItemManifId = null" class="px-3 py-1.5 rounded-lg bg-[#EBE5D8] text-xs font-semibold">
                          Cancelar
                        </button>
                        <button
                          type="submit"
                          :disabled="isSubmitting || Object.keys(itemErrors).length > 0"
                          class="px-4 py-1.5 rounded-lg bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] text-xs font-bold disabled:opacity-50"
                        >
                          {{ itemFormMode === 'batch' ? `Crear Lote (${itemForm.quantity || 0})` : 'Registrar Ejemplar' }}
                        </button>
                      </div>
                    </form>

                    <!-- Items List -->
                    <div v-if="(manif.items || []).length > 0" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                      <div
                        v-for="item in manif.items"
                        :key="item.id"
                        class="p-2.5 rounded-lg bg-[#F3EFE6] border border-[#E3DAC9] flex items-center justify-between gap-2"
                      >
                        <div class="min-w-0">
                          <div class="flex items-center gap-1.5 flex-wrap">
                            <span class="font-mono font-bold text-xs text-[#1C241E]">{{ item.barcode }}</span>
                            <span
                              class="px-2 py-0.5 rounded-full text-[10px] font-semibold"
                              :class="itemStatusClass(item.status)"
                            >
                              {{ itemStatusLabel(item.status) }}
                            </span>
                          </div>
                          <p class="text-[11px] text-[#4A584E] truncate">
                            {{ item.currentBranch?.name || 'Sede asignada' }}
                            <span v-if="item.shelfLocation" class="font-mono text-[#6E7B72]"> · {{ item.shelfLocation }}</span>
                          </p>
                        </div>

                        <button
                          type="button"
                          :disabled="isProtectedStatus(item.status)"
                          :title="isProtectedStatus(item.status) ? 'No se puede eliminar un ejemplar en circulación' : 'Eliminar ejemplar'"
                          :aria-label="'Eliminar ejemplar ' + item.barcode"
                          @click="requestDelete('item', item, item.barcode)"
                          :class="[
                            'p-1.5 rounded-lg border transition-colors shrink-0',
                            isProtectedStatus(item.status)
                              ? 'bg-[#EBE5D8] text-[#A69B89] border-[#E3DAC9] opacity-40 cursor-not-allowed'
                              : 'bg-[#F9EDED] hover:bg-[#8C433E] text-[#8C433E] hover:text-[#F9F6F0] border-[#8C433E]/20'
                          ]"
                        >
                          <Trash2 class="w-3.5 h-3.5" />
                        </button>
                      </div>
                    </div>
                    <p v-else class="text-[11px] text-[#6E7B72] italic">
                      Sin ejemplares físicos registrados en esta edición.
                    </p>
                  </div>
                </div>
              </div>
            </div>
          </template>
        </div>

        <!-- Footer -->
        <div class="p-4 border-t border-[#E3DAC9] bg-[#F3EFE6] flex justify-end shrink-0">
          <button
            type="button"
            @click="$emit('close')"
            class="px-5 py-2.5 min-h-[40px] rounded-xl bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] font-bold text-xs"
          >
            Listo
          </button>
        </div>
      </div>

      <!-- Delete Sub-Entity Confirmation Modal -->
      <ConfirmModal
        :is-open="isConfirmDeleteOpen"
        title="¿Confirmar eliminación?"
        :message="deleteConfirmMessage"
        confirm-label="Eliminar"
        cancel-label="Cancelar"
        :is-destructive="true"
        :is-submitting="isDeleting"
        @confirm="confirmDelete"
        @cancel="closeDeleteModal"
      />
    </div>
  </Teleport>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import { Layers, X, Plus, Trash2, PackagePlus } from 'lucide-vue-next';
import { apiService } from '../services/api';
import { useToast } from '../composables/useToast';
import { useFocusTrap } from '../composables/useFocusTrap';
import ConfirmModal from './ConfirmModal.vue';

const props = defineProps({
  isOpen: { type: Boolean, default: false },
  work: { type: Object, default: null },
  branches: { type: Array, default: () => [] }
});

const emit = defineEmits(['close', 'catalog-updated']);

const toast = useToast();
const modalRef = ref(null);
useFocusTrap(modalRef, computed(() => props.isOpen), () => emit('close'));

const isLoading = ref(false);
const isSubmitting = ref(false);
const detailWork = ref(null);
const languages = ref([]);
const localBranches = ref([]);

const branches = computed(() => (props.branches?.length ? props.branches : localBranches.value));

// Expression form state
const showExpressionForm = ref(false);
const exprForm = reactive({ language_id: null, type: 'Texto Impreso', revision_year: '', description: '' });
const exprTouched = reactive({ language_id: false });

const exprErrors = computed(() => {
  const errs = {};
  if (!exprForm.language_id) {
    errs.language_id = 'Selecciona un idioma para la expresión.';
  }
  return errs;
});

// Manifestation form state
const activeManifestationExprId = ref(null);
const manifForm = reactive({ format: '', isbn: '', publisher: '', publication_year: '' });
const manifTouched = reactive({ format: false });

const manifErrors = computed(() => {
  const errs = {};
  if (!String(manifForm.format || '').trim()) {
    errs.format = 'El formato es obligatorio.';
  }
  return errs;
});

// Item / Batch form state
const activeItemManifId = ref(null);
const itemFormMode = ref('single');
const itemForm = reactive({ branch_id: null, quantity: 5, barcode: '', shelf_location: '' });
const itemTouched = reactive({ branch_id: false, quantity: false });

const itemErrors = computed(() => {
  const errs = {};
  if (!itemForm.branch_id) {
    errs.branch_id = 'La sede física es obligatoria.';
  }
  if (itemFormMode.value === 'batch') {
    const qty = Number(itemForm.quantity);
    if (!Number.isInteger(qty) || qty < 1 || qty > 50) {
      errs.quantity = 'Ingresa un número entero entre 1 y 50.';
    }
  }
  return errs;
});

// Delete modal state
const isConfirmDeleteOpen = ref(false);
const isDeleting = ref(false);
const pendingDelete = ref(null);

const deleteConfirmMessage = computed(() => {
  if (!pendingDelete.value) return '';
  return `¿Deseas eliminar "${pendingDelete.value.label}" del catálogo? Esta acción no se puede deshacer.`;
});

const isProtectedStatus = (status) => ['loaned', 'in_transit', 'reserved'].includes(String(status || '').toLowerCase());

const itemStatusLabel = (status) => {
  const map = { available: 'Disponible', loaned: 'Prestado', in_transit: 'En tránsito', reserved: 'Reservado', lost: 'Extraviado' };
  return map[status] || status;
};

const itemStatusClass = (status) => {
  if (status === 'available') return 'bg-[#E9F2EB] text-[#2D5A3F] border border-[#2D5A3F]/20';
  if (status === 'in_transit') return 'bg-[#F5EFEB] text-[#9E4E36] border border-[#9E4E36]/30';
  if (status === 'loaned' || status === 'lost') return 'bg-[#F9EDED] text-[#8C433E] border border-[#8C433E]/30';
  return 'bg-[#EBE5D8] text-[#4A584E] border border-[#E3DAC9]';
};

const loadWorkDetail = async () => {
  if (!props.work?.id) return;
  isLoading.value = true;
  try {
    const requests = [apiService.getWorkById(props.work.id)];
    if (languages.value.length === 0) requests.push(apiService.getLanguages());
    if (!props.branches?.length && localBranches.value.length === 0) requests.push(apiService.getBranches());

    const results = await Promise.all(requests);
    detailWork.value = results[0]?.data || null;
    if (languages.value.length === 0 && results[1]?.data) {
      languages.value = results[1].data;
    }
    if (!props.branches?.length && localBranches.value.length === 0) {
      const branchIdx = results.length - 1;
      if (results[branchIdx]?.data && branchIdx > 0) {
        localBranches.value = results[branchIdx].data;
      }
    }
  } catch (err) {
    toast.error(err?.data?.message || 'No se pudo cargar la estructura editorial de la obra.');
  } finally {
    isLoading.value = false;
  }
};

watch(() => [props.isOpen, props.work?.id], ([open]) => {
  if (open) {
    showExpressionForm.value = false;
    activeManifestationExprId.value = null;
    activeItemManifId.value = null;
    void loadWorkDetail();
  }
});

const toggleExpressionForm = () => {
  showExpressionForm.value = !showExpressionForm.value;
  exprForm.language_id = languages.value[0]?.id ?? null;
  exprForm.type = 'Texto Impreso';
  exprForm.revision_year = '';
  exprForm.description = '';
  exprTouched.language_id = false;
};

const submitExpression = async () => {
  exprTouched.language_id = true;
  if (Object.keys(exprErrors.value).length > 0 || !detailWork.value) return;

  isSubmitting.value = true;
  try {
    await apiService.createExpression(detailWork.value.id, {
      language_id: Number(exprForm.language_id),
      type: exprForm.type.trim() || 'Texto Impreso',
      revision_year: exprForm.revision_year ? Number(exprForm.revision_year) : null,
      description: exprForm.description.trim() || null
    });
    toast.success('Nueva expresión registrada correctamente.');
    showExpressionForm.value = false;
    await loadWorkDetail();
    emit('catalog-updated');
  } catch (err) {
    const firstErr = err?.data?.errors ? Object.values(err.data.errors).flat()[0] : null;
    toast.error(firstErr || err?.data?.message || 'No fue posible registrar la expresión.');
  } finally {
    isSubmitting.value = false;
  }
};

const openManifestationForm = (exprId) => {
  activeManifestationExprId.value = activeManifestationExprId.value === exprId ? null : exprId;
  manifForm.format = '';
  manifForm.isbn = '';
  manifForm.publisher = '';
  manifForm.publication_year = '';
  manifTouched.format = false;
};

const submitManifestation = async (exprId) => {
  manifTouched.format = true;
  if (Object.keys(manifErrors.value).length > 0) return;

  isSubmitting.value = true;
  try {
    await apiService.createManifestation(exprId, {
      format: manifForm.format.trim(),
      isbn: manifForm.isbn.trim() || null,
      publisher: manifForm.publisher.trim() || null,
      publication_year: manifForm.publication_year ? Number(manifForm.publication_year) : null
    });
    toast.success('Nueva edición registrada correctamente.');
    activeManifestationExprId.value = null;
    await loadWorkDetail();
    emit('catalog-updated');
  } catch (err) {
    const firstErr = err?.data?.errors ? Object.values(err.data.errors).flat()[0] : null;
    toast.error(firstErr || err?.data?.message || 'No fue posible registrar la edición.');
  } finally {
    isSubmitting.value = false;
  }
};

const openItemForm = (manifId, mode) => {
  if (activeItemManifId.value === manifId && itemFormMode.value === mode) {
    activeItemManifId.value = null;
    return;
  }
  activeItemManifId.value = manifId;
  itemFormMode.value = mode;
  itemForm.branch_id = branches.value[0]?.id ?? null;
  itemForm.quantity = 5;
  itemForm.barcode = '';
  itemForm.shelf_location = '';
  itemTouched.branch_id = false;
  itemTouched.quantity = false;
};

const submitItemForm = async (manifId) => {
  itemTouched.branch_id = true;
  itemTouched.quantity = true;
  if (Object.keys(itemErrors.value).length > 0) return;

  isSubmitting.value = true;
  try {
    if (itemFormMode.value === 'batch') {
      const res = await apiService.batchCreateItems(manifId, {
        branch_id: Number(itemForm.branch_id),
        quantity: Number(itemForm.quantity),
        shelf_location: itemForm.shelf_location.trim() || null
      });
      toast.success(res?.message || `Se registraron ${itemForm.quantity} ejemplares correctamente.`);
    } else {
      const res = await apiService.createItem(manifId, {
        branch_id: Number(itemForm.branch_id),
        barcode: itemForm.barcode.trim() || null,
        shelf_location: itemForm.shelf_location.trim() || null
      });
      toast.success(res?.message || 'Ejemplar registrado correctamente.');
    }

    activeItemManifId.value = null;
    await loadWorkDetail();
    emit('catalog-updated');
  } catch (err) {
    const firstErr = err?.data?.errors ? Object.values(err.data.errors).flat()[0] : null;
    toast.error(firstErr || err?.data?.message || 'No fue posible registrar el ejemplar.');
  } finally {
    isSubmitting.value = false;
  }
};

const requestDelete = (kind, entity, label) => {
  pendingDelete.value = { kind, id: entity.id, label };
  isConfirmDeleteOpen.value = true;
};

const closeDeleteModal = () => {
  if (isDeleting.value) return;
  isConfirmDeleteOpen.value = false;
  pendingDelete.value = null;
};

const confirmDelete = async () => {
  if (!pendingDelete.value) return;
  const target = pendingDelete.value;
  isDeleting.value = true;
  try {
    if (target.kind === 'expression') {
      await apiService.deleteExpression(target.id);
    } else if (target.kind === 'manifestation') {
      await apiService.deleteManifestation(target.id);
    } else if (target.kind === 'item') {
      await apiService.deleteItem(target.id);
    }
    toast.success(`"${target.label}" eliminado correctamente.`);
    await loadWorkDetail();
    emit('catalog-updated');
  } catch (err) {
    toast.error(err?.data?.message || 'No se pudo completar la eliminación.');
  } finally {
    isDeleting.value = false;
    isConfirmDeleteOpen.value = false;
    pendingDelete.value = null;
  }
};
</script>
