<template>
  <div class="space-y-6 font-sans">
    <!-- Header & Status Filters -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h3 class="text-base sm:text-lg font-bold font-serif text-[#1C241E] flex items-center gap-2">
          <Truck class="w-5 h-5 text-[#9E4E36]" />
          <span>Transferencias Interbibliotecarias y Repatriaciones (ILL)</span>
        </h3>
        <p class="text-xs text-[#4A584E] mt-0.5">
          Supervisa traslados en curso y confirma la recepción en sede destino para habilitar ejemplares.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex items-center bg-[#EBE5D8] p-1 rounded-xl border border-[#E3DAC9] text-xs">
          <button
            v-for="tab in statusTabs"
            :key="tab.value"
            type="button"
            @click="selectStatus(tab.value)"
            :class="selectedStatus === tab.value ? 'bg-[#2D5A3F] text-[#F9F6F0] font-bold shadow-xs' : 'text-[#4A584E] hover:text-[#1C241E]'"
            class="px-3 py-1.5 rounded-lg transition-all whitespace-nowrap"
          >
            {{ tab.label }}
          </button>
        </div>

        <button
          type="button"
          @click="loadTransfers"
          :disabled="isLoading"
          class="px-3 py-2 min-h-[38px] rounded-xl bg-[#FBF9F4] hover:bg-[#EBE5D8] text-[#1C241E] border border-[#E3DAC9] text-xs font-semibold flex items-center gap-1.5 transition-colors disabled:opacity-50"
          aria-label="Actualizar lista de transferencias"
        >
          <RefreshCw class="w-3.5 h-3.5" :class="{ 'animate-spin': isLoading }" />
          <span>Actualizar</span>
        </button>
      </div>
    </div>

    <!-- Error Banner -->
    <div v-if="errorMessage" role="alert" class="p-4 rounded-xl bg-[#F9EDED] border border-[#8C433E]/30 text-xs text-[#8C433E] font-medium">
      {{ errorMessage }}
    </div>

    <!-- Loading Skeleton -->
    <div v-if="isLoading" class="paper-card rounded-xl border border-[#E3DAC9] p-6 space-y-3 animate-pulse">
      <div v-for="n in 3" :key="'transfer-skel-' + n" class="h-14 bg-[#EBE5D8]/70 rounded-xl"></div>
    </div>

    <!-- Empty State -->
    <div v-else-if="transfers.length === 0" class="paper-card rounded-xl p-8 border border-[#E3DAC9] text-center text-xs text-[#4A584E] space-y-2">
      <Truck class="w-9 h-9 mx-auto text-[#7D8D81]/60 stroke-[1.5]" />
      <p class="font-serif font-bold text-sm text-[#1C241E]">No hay transferencias registradas en este estado</p>
      <p>Las solicitudes ILL del catálogo y las repatriaciones por devolución intersede aparecerán aquí.</p>
    </div>

    <!-- Transfers List -->
    <div v-else class="space-y-3">
      <div
        v-for="transfer in transfers"
        :key="transfer.id"
        class="paper-card rounded-xl p-4 sm:p-5 border border-[#E3DAC9] shadow-paper-sm flex flex-col lg:flex-row lg:items-center justify-between gap-4"
      >
        <!-- Left Info -->
        <div class="space-y-2 flex-1 min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-mono text-xs font-bold text-[#2D5A3F] bg-[#E9F2EB] px-2.5 py-0.5 rounded-md border border-[#2D5A3F]/20">
              ILL-#{{ transfer.id }}
            </span>
            <span class="font-mono text-xs font-semibold text-[#1C241E] bg-[#EBE5D8] px-2.5 py-0.5 rounded-md border border-[#E3DAC9]">
              {{ transfer.barcode || `Ejemplar #${transfer.itemId}` }}
            </span>
            <span
              class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
              :class="statusBadgeClass(transfer.status)"
            >
              {{ statusLabel(transfer.status) }}
            </span>
            <span
              v-if="transfer.reason"
              class="text-[11px] px-2 py-0.5 rounded-md bg-[#F5EFEB] text-[#9E4E36] border border-[#9E4E36]/20 font-medium"
            >
              {{ reasonLabel(transfer.reason) }}
            </span>
          </div>

          <h4 class="font-serif font-bold text-sm sm:text-base text-[#1C241E] truncate">
            {{ transfer.workTitle || `Ejemplar #${transfer.itemId}` }}
          </h4>

          <div class="flex flex-wrap items-center gap-2 text-xs text-[#4A584E]">
            <span class="font-semibold text-[#1C241E]">{{ transfer.originBranch?.name || `Sede #${transfer.originBranch?.id}` }}</span>
            <ArrowRight class="w-3.5 h-3.5 text-[#9E4E36] shrink-0" />
            <span class="font-semibold text-[#2D5A3F]">{{ transfer.destinationBranch?.name || `Sede #${transfer.destinationBranch?.id}` }}</span>
            <span v-if="transfer.shelfLocation" class="text-[11px] font-mono text-[#6E7B72]">
              · Estante: {{ transfer.shelfLocation }}
            </span>
          </div>
        </div>

        <!-- Right Actions (Confirm Receipt / Declare Lost) -->
        <div
          v-if="(transfer.status === 'in_transit' || transfer.status === 'pending') && (canConfirmReceipt(transfer) || canMarkLost)"
          class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 shrink-0"
        >
          <template v-if="transfer.status === 'in_transit' && canConfirmReceipt(transfer)">
            <input
              v-model="shelfInputs[transfer.id]"
              type="text"
              :aria-label="'Nueva ubicación en estante para transferencia ' + transfer.id"
              placeholder="Estante destino (opcional)"
              class="px-3 py-2 rounded-xl bg-[#FBF9F4] border border-[#E2DCCF] text-xs font-mono text-[#1C241E] focus:outline-none focus:ring-2 focus:ring-[#2D5A3F]/20 focus:border-[#2D5A3F] w-full sm:w-48"
            />
            <button
              type="button"
              :disabled="receivingId === transfer.id || reportingLostId === transfer.id"
              @click="confirmReceipt(transfer)"
              class="px-4 py-2.5 min-h-[40px] rounded-xl bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] text-xs font-bold shadow-xs transition-colors flex items-center justify-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
            >
              <CheckCircle2 class="w-4 h-4 shrink-0" />
              <span>{{ receivingId === transfer.id ? 'Confirmando...' : 'Confirmar Recepción' }}</span>
            </button>
          </template>

          <button
            v-if="canMarkLost"
            type="button"
            :disabled="receivingId === transfer.id || reportingLostId === transfer.id"
            @click="openMarkLostModal(transfer)"
            class="px-3.5 py-2.5 min-h-[40px] rounded-xl bg-[#F9EDED] hover:bg-[#F2DFDF] text-[#8C433E] border border-[#8C433E]/30 text-xs font-bold transition-colors flex items-center justify-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
          >
            <AlertTriangle class="w-4 h-4 shrink-0" />
            <span>Declarar Extravío</span>
          </button>
        </div>

        <div
          v-else-if="transfer.status === 'in_transit'"
          class="text-[11px] text-[#6E7B72] italic shrink-0"
        >
          Esperando recepción en {{ transfer.destinationBranch?.name || `Sede #${transfer.destinationBranch?.id}` }}
        </div>
      </div>
    </div>

    <!-- Incident / Lost-in-Transit Confirmation Modal (RF5.6 / US4-04) -->
    <ConfirmModal
      :is-open="isIncidentModalOpen"
      title="Declarar Extravío en Tránsito"
      message="Esta acción marcará la transferencia como fallida y cambiará permanentemente el ejemplar a estado extraviado."
      confirm-label="Confirmar Extravío"
      cancel-label="Cancelar"
      :is-destructive="true"
      :is-submitting="reportingLostId !== null"
      @confirm="submitMarkLost"
      @cancel="closeMarkLostModal"
    >
      <template #context>
        <div v-if="incidentTransfer" class="space-y-3">
          <div class="p-3 rounded-xl bg-[#F5F1E8] border border-[#E3DAC9] text-xs space-y-1">
            <div class="flex items-center justify-between gap-2">
              <span class="font-mono font-bold text-[#2D5A3F]">ILL-#{{ incidentTransfer.id }}</span>
              <span class="font-mono font-semibold text-[#1C241E]">
                {{ incidentTransfer.barcode || `Ejemplar #${incidentTransfer.itemId}` }}
              </span>
            </div>
            <p class="font-serif font-bold text-[#1C241E] truncate">
              {{ incidentTransfer.workTitle || `Ejemplar #${incidentTransfer.itemId}` }}
            </p>
            <p class="text-[11px] text-[#4A584E]">
              {{ incidentTransfer.originBranch?.name || `Sede #${incidentTransfer.originBranch?.id}` }}
              →
              {{ incidentTransfer.destinationBranch?.name || `Sede #${incidentTransfer.destinationBranch?.id}` }}
            </p>
          </div>

          <div class="space-y-1.5">
            <label for="incident-reason-input" class="block text-xs font-semibold text-[#1C241E]">
              Motivo de la incidencia o extravío <span class="text-[#8C433E]">*</span>
            </label>
            <textarea
              id="incident-reason-input"
              v-model="incidentReason"
              rows="3"
              maxlength="500"
              placeholder="Ej. Ejemplar sin registro de llegada tras 15 días en valija intersede."
              @blur="incidentReasonTouched = true"
              @input="incidentReasonTouched = true"
              :aria-invalid="incidentReasonTouched && !!incidentReasonError"
              :class="[
                'w-full px-3 py-2 rounded-xl bg-[#FBF9F4] border text-xs text-[#1C241E] placeholder-[#7D8D81] focus:outline-none focus:ring-2 transition-colors',
                incidentReasonTouched && incidentReasonError
                  ? 'border-[#8C433E] focus:ring-[#8C433E]/20 focus:border-[#8C433E]'
                  : 'border-[#E2DCCF] focus:ring-[#2D5A3F]/20 focus:border-[#2D5A3F]'
              ]"
            ></textarea>
            <p
              v-if="incidentReasonTouched && incidentReasonError"
              role="alert"
              class="text-[11px] font-medium text-[#8C433E]"
            >
              {{ incidentReasonError }}
            </p>
          </div>
        </div>
      </template>
    </ConfirmModal>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { Truck, RefreshCw, ArrowRight, CheckCircle2, AlertTriangle } from 'lucide-vue-next';
import ConfirmModal from '../components/ConfirmModal.vue';
import { apiService } from '../services/api';
import { useAuth } from '../composables/useAuth';
import { useToast } from '../composables/useToast';

const emit = defineEmits(['transfer-received']);

const { userRole, userBranchId } = useAuth();
const toast = useToast();

const statusTabs = [
  { value: 'in_transit', label: 'En Tránsito' },
  { value: 'all', label: 'Todas' },
  { value: 'completed', label: 'Completadas' },
  { value: 'failed', label: 'Incidencias' }
];

const selectedStatus = ref('in_transit');
const transfers = ref([]);
const isLoading = ref(false);
const errorMessage = ref('');
const receivingId = ref(null);
const reportingLostId = ref(null);
const shelfInputs = reactive({});

const isIncidentModalOpen = ref(false);
const incidentTransfer = ref(null);
const incidentReason = ref('');
const incidentReasonTouched = ref(false);

const canMarkLost = computed(() => {
  return userRole.value === 'admin' || userRole.value === 'network_librarian';
});

const incidentReasonError = computed(() => {
  const trimmed = String(incidentReason.value || '').trim();
  if (!trimmed) {
    return 'Debes indicar el motivo de la incidencia o extravío en transporte.';
  }
  if (trimmed.length < 5) {
    return 'El motivo del extravío debe tener al menos 5 caracteres.';
  }
  if (trimmed.length > 500) {
    return 'El motivo del extravío no puede exceder los 500 caracteres.';
  }
  return '';
});

const statusLabel = (status) => {
  const labels = {
    in_transit: 'En Tránsito',
    completed: 'Completada',
    pending: 'Pendiente',
    failed: 'Fallida',
    lost: 'Extraviada'
  };
  return labels[status] || status;
};

const statusBadgeClass = (status) => {
  if (status === 'completed') return 'bg-[#E9F2EB] text-[#2D5A3F] border-[#2D5A3F]/20';
  if (status === 'in_transit') return 'bg-[#F5EFEB] text-[#9E4E36] border-[#9E4E36]/30';
  if (status === 'failed' || status === 'lost') return 'bg-[#F9EDED] text-[#8C433E] border-[#8C433E]/30';
  return 'bg-[#EBE5D8] text-[#4A584E] border-[#E3DAC9]';
};

const reasonLabel = (reason) => {
  if (reason === 'repatriation') return 'Repatriación';
  if (reason === 'ill_request') return 'Préstamo ILL';
  if (reason === 'same_branch_relocation') return 'Reubicación Local';
  return reason;
};

const canConfirmReceipt = (transfer) => {
  if (userRole.value === 'admin' || userRole.value === 'network_librarian') {
    return true;
  }
  if (userRole.value === 'librarian' && userBranchId.value !== null) {
    return Number(userBranchId.value) === Number(transfer.destinationBranch?.id);
  }
  return false;
};

const loadTransfers = async () => {
  isLoading.value = true;
  errorMessage.value = '';
  try {
    const res = await apiService.getTransfers({ status: selectedStatus.value });
    transfers.value = Array.isArray(res?.data) ? res.data : [];
  } catch (err) {
    errorMessage.value = err?.data?.message || err?.message || 'No fue posible cargar las transferencias.';
    transfers.value = [];
  } finally {
    isLoading.value = false;
  }
};

const selectStatus = (status) => {
  selectedStatus.value = status;
  void loadTransfers();
};

const confirmReceipt = async (transfer) => {
  receivingId.value = transfer.id;
  try {
    const shelfLocation = String(shelfInputs[transfer.id] || '').trim();
    const payload = shelfLocation ? { shelf_location: shelfLocation } : {};

    await apiService.receiveTransfer(transfer.id, payload);
    delete shelfInputs[transfer.id];

    toast.add({
      title: 'Recepción Confirmada',
      message: `El ejemplar ${transfer.barcode || `#${transfer.itemId}`} ya está disponible en ${transfer.destinationBranch?.name || 'la sede destino'}.`,
      type: 'success',
      tag: 'Transferencia'
    });

    await loadTransfers();
    emit('transfer-received');
  } catch (err) {
    toast.add({
      title: 'Error al Confirmar Recepción',
      message: err?.data?.message || err?.message || 'No fue posible confirmar la recepción de la transferencia.',
      type: 'error',
      tag: 'Transferencia'
    });
  } finally {
    receivingId.value = null;
  }
};

const openMarkLostModal = (transfer) => {
  incidentTransfer.value = transfer;
  incidentReason.value = '';
  incidentReasonTouched.value = false;
  isIncidentModalOpen.value = true;
};

const closeMarkLostModal = () => {
  if (reportingLostId.value !== null) return;
  isIncidentModalOpen.value = false;
  incidentTransfer.value = null;
  incidentReason.value = '';
  incidentReasonTouched.value = false;
};

const submitMarkLost = async () => {
  incidentReasonTouched.value = true;
  if (!incidentTransfer.value || incidentReasonError.value) {
    return;
  }

  const target = incidentTransfer.value;
  reportingLostId.value = target.id;
  try {
    await apiService.markTransferLost(target.id, {
      reason: String(incidentReason.value).trim()
    });

    toast.add({
      title: 'Extravío Registrado',
      message: `La transferencia ILL-#${target.id} fue cerrada como fallida y el ejemplar ${target.barcode || `#${target.itemId}`} quedó marcado como extraviado.`,
      type: 'info',
      tag: 'Incidencia ILL'
    });

    isIncidentModalOpen.value = false;
    incidentTransfer.value = null;
    incidentReason.value = '';
    incidentReasonTouched.value = false;

    await loadTransfers();
    emit('transfer-received');
  } catch (err) {
    const validationError = err?.data?.errors
      ? Object.values(err.data.errors).flat()[0]
      : null;
    toast.add({
      title: 'Error al Declarar Extravío',
      message: err?.data?.message || validationError || err?.message || 'No fue posible registrar la incidencia en transporte.',
      type: 'error',
      tag: 'Incidencia ILL'
    });
  } finally {
    reportingLostId.value = null;
  }
};

onMounted(() => {
  void loadTransfers();
});
</script>
