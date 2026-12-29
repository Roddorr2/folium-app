<template>
  <div class="space-y-6 font-sans">
    <!-- Header & Status Filters -->
    <div
      class="flex flex-col sm:flex-row sm:items-center justify-between gap-4"
    >
      <div>
        <h3
          class="text-base sm:text-lg font-bold font-serif text-[#1C241E] flex items-center gap-2"
        >
          <Bookmark class="w-5 h-5 text-[#2D5A3F]" />
          <span>Cola de Reservas y Retiros en Mostrador</span>
        </h3>
        <p class="text-xs text-[#4A584E] mt-0.5">
          Supervisa las reservas en espera y los ejemplares retenidos para
          retiro dentro de la ventana de 48 horas.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div
          class="inline-flex items-center bg-[#EBE5D8] p-1 rounded-xl border border-[#E3DAC9] text-xs"
        >
          <button
            v-for="tab in statusTabs"
            :key="tab.value"
            type="button"
            @click="selectStatus(tab.value)"
            :class="
              selectedStatus === tab.value
                ? 'bg-[#2D5A3F] text-[#F9F6F0] font-bold shadow-xs'
                : 'text-[#4A584E] hover:text-[#1C241E]'
            "
            class="px-3 py-1.5 rounded-lg transition-all whitespace-nowrap"
          >
            {{ tab.label }}
          </button>
        </div>

        <button
          type="button"
          @click="loadReservations"
          :disabled="isLoading"
          class="px-3 py-2 min-h-[38px] rounded-xl bg-[#FBF9F4] hover:bg-[#EBE5D8] text-[#1C241E] border border-[#E3DAC9] text-xs font-semibold flex items-center gap-1.5 transition-colors disabled:opacity-50"
          aria-label="Actualizar cola de reservas"
        >
          <RefreshCw
            class="w-3.5 h-3.5"
            :class="{ 'animate-spin': isLoading }"
          />
          <span>Actualizar</span>
        </button>
      </div>
    </div>

    <!-- Error Banner -->
    <div
      v-if="errorMessage"
      role="alert"
      class="p-4 rounded-xl bg-[#F9EDED] border border-[#8C433E]/30 text-xs text-[#8C433E] font-medium"
    >
      {{ errorMessage }}
    </div>

    <!-- Loading Skeleton -->
    <div
      v-if="isLoading"
      class="paper-card rounded-xl border border-[#E3DAC9] p-6 space-y-3 animate-pulse"
    >
      <div
        v-for="n in 3"
        :key="'res-skel-' + n"
        class="h-14 bg-[#EBE5D8]/70 rounded-xl"
      ></div>
    </div>

    <!-- Empty State -->
    <div
      v-else-if="reservations.length === 0"
      class="paper-card rounded-xl p-8 border border-[#E3DAC9] text-center text-xs text-[#4A584E] space-y-2"
    >
      <Bookmark class="w-9 h-9 mx-auto text-[#7D8D81]/60 stroke-[1.5]" />
      <p class="font-serif font-bold text-sm text-[#1C241E]">
        No hay reservas registradas en este estado
      </p>
      <p>
        Cuando los lectores se unan a la cola de una obra sin stock, sus
        solicitudes aparecerán aquí.
      </p>
    </div>

    <!-- Reservations List -->
    <div v-else class="space-y-3">
      <div
        v-for="res in reservations"
        :key="res.id"
        class="paper-card rounded-xl p-4 sm:p-5 border border-[#E3DAC9] shadow-paper-sm flex flex-col lg:flex-row lg:items-center justify-between gap-4"
      >
        <div class="space-y-2 flex-1 min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span
              class="font-mono text-xs font-bold text-[#2D5A3F] bg-[#E9F2EB] px-2.5 py-0.5 rounded-md border border-[#2D5A3F]/20"
            >
              RES-#{{ res.id }}
            </span>
            <span
              class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
              :class="statusBadgeClass(res.status)"
            >
              {{ statusLabel(res.status) }}
            </span>
            <span
              v-if="res.status === 'pending' && res.queuePosition"
              class="font-mono text-[11px] font-bold px-2 py-0.5 rounded-md bg-[#F5EFEB] text-[#9E4E36] border border-[#9E4E36]/20"
            >
              Turno #{{ res.queuePosition }}
            </span>
            <span
              v-if="res.assignedItem?.barcode"
              class="font-mono text-xs font-semibold text-[#1C241E] bg-[#EBE5D8] px-2.5 py-0.5 rounded-md border border-[#E3DAC9]"
            >
              {{ res.assignedItem.barcode }}
            </span>
          </div>

          <h4
            class="font-serif font-bold text-sm sm:text-base text-[#1C241E] truncate"
          >
            {{ res.work?.title || `Obra #${res.work?.id}` }}
          </h4>

          <div
            class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[#4A584E]"
          >
            <span>
              Lector:
              <strong class="text-[#1C241E]">{{
                res.borrower?.name || "Registrado"
              }}</strong>
              <span
                v-if="res.borrower?.dni"
                class="font-mono text-[11px] text-[#6E7B72]"
              >
                (DNI {{ res.borrower.dni }})</span
              >
            </span>
            <span>
              Retiro:
              <strong class="text-[#2D5A3F]">{{
                res.pickupBranch?.name || `Sede #${res.pickupBranch?.id}`
              }}</strong>
            </span>
            <span
              v-if="res.expiresAt && res.status === 'ready'"
              class="text-[11px] font-mono text-[#9E4E36] font-semibold"
            >
              Vence: {{ formatDate(res.expiresAt) }}
            </span>
          </div>
        </div>

        <div
          v-if="res.status === 'pending' || res.status === 'ready'"
          class="flex items-center gap-2 shrink-0"
        >
          <button
            type="button"
            :disabled="cancellingId === res.id"
            @click="openCancelModal(res)"
            class="px-3.5 py-2.5 min-h-[40px] rounded-xl bg-[#F9EDED] hover:bg-[#F2DFDF] text-[#8C433E] border border-[#8C433E]/30 text-xs font-bold transition-colors flex items-center justify-center gap-1.5 disabled:opacity-50 whitespace-nowrap"
          >
            <XCircle class="w-4 h-4 shrink-0" />
            <span>Cancelar Reserva</span>
          </button>
        </div>
      </div>
    </div>

    <ConfirmModal
      :is-open="isCancelModalOpen"
      title="¿Cancelar reserva?"
      :message="cancelModalMessage"
      confirm-label="Confirmar Cancelación"
      cancel-label="Volver"
      :is-destructive="true"
      :is-submitting="cancellingId !== null"
      @confirm="confirmCancel"
      @cancel="closeCancelModal"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from "vue";
import { Bookmark, RefreshCw, XCircle } from "lucide-vue-next";
import ConfirmModal from "../components/ConfirmModal.vue";
import { apiService } from "../services/api";
import { useToast } from "../composables/useToast";

const emit = defineEmits(["reservation-updated"]);

const toast = useToast();

const statusTabs = [
  { value: "active", label: "Activas" },
  { value: "ready", label: "Listas para Retiro" },
  { value: "pending", label: "En Cola" },
  { value: "all", label: "Todas" },
];

const selectedStatus = ref("active");
const reservations = ref([]);
const isLoading = ref(false);
const errorMessage = ref("");
const cancellingId = ref(null);
const isCancelModalOpen = ref(false);
const cancelTarget = ref(null);

const cancelModalMessage = computed(() => {
  if (!cancelTarget.value) return "";
  const title =
    cancelTarget.value.work?.title || `Obra #${cancelTarget.value.work?.id}`;
  if (cancelTarget.value.status === "ready") {
    return `Se cancelará la retención de "${title}". Si hay otro lector en cola, el ejemplar se le asignará automáticamente; de lo contrario volverá a estar disponible.`;
  }
  return `Se retirará a ${cancelTarget.value.borrower?.name || "el lector"} de la cola de "${title}".`;
});

const statusLabel = (status) => {
  const labels = {
    pending: "En Cola",
    ready: "Lista para Retiro",
    fulfilled: "Entregada",
    cancelled: "Cancelada",
    expired: "Vencida",
  };
  return labels[status] || status;
};

const statusBadgeClass = (status) => {
  if (status === "ready")
    return "bg-[#E9F2EB] text-[#2D5A3F] border-[#2D5A3F]/30";
  if (status === "pending")
    return "bg-[#F5EFEB] text-[#9E4E36] border-[#9E4E36]/30";
  if (status === "fulfilled")
    return "bg-[#E9F2EB] text-[#2D5A3F] border-[#2D5A3F]/20";
  if (status === "cancelled" || status === "expired")
    return "bg-[#F9EDED] text-[#8C433E] border-[#8C433E]/30";
  return "bg-[#EBE5D8] text-[#4A584E] border-[#E3DAC9]";
};

const formatDate = (iso) => {
  if (!iso) return "";
  try {
    return new Date(iso).toLocaleString("es-PE", {
      month: "short",
      day: "2-digit",
      hour: "2-digit",
      minute: "2-digit",
    });
  } catch {
    return String(iso);
  }
};

const loadReservations = async () => {
  isLoading.value = true;
  errorMessage.value = "";
  try {
    const res = await apiService.getReservations({
      status: selectedStatus.value,
      scope: "staff",
    });
    reservations.value = Array.isArray(res?.data) ? res.data : [];
  } catch (err) {
    errorMessage.value =
      err?.data?.message ||
      err?.message ||
      "No fue posible cargar la cola de reservas.";
    reservations.value = [];
  } finally {
    isLoading.value = false;
  }
};

const selectStatus = (status) => {
  selectedStatus.value = status;
  void loadReservations();
};

const openCancelModal = (res) => {
  cancelTarget.value = res;
  isCancelModalOpen.value = true;
};

const closeCancelModal = () => {
  if (cancellingId.value !== null) return;
  isCancelModalOpen.value = false;
  cancelTarget.value = null;
};

const confirmCancel = async () => {
  if (!cancelTarget.value) return;
  const target = cancelTarget.value;
  cancellingId.value = target.id;
  try {
    await apiService.cancelReservation(target.id);
    toast.add({
      title: "Reserva Cancelada",
      message: `La reserva de "${target.work?.title || "la obra seleccionada"}" fue cancelada correctamente.`,
      type: "info",
      tag: "Reservas",
    });
    await loadReservations();
    emit("reservation-updated");
  } catch (err) {
    toast.add({
      title: "Error al Cancelar",
      message:
        err?.data?.message ||
        err?.message ||
        "No fue posible cancelar la reserva.",
      type: "error",
      tag: "Reservas",
    });
  } finally {
    cancellingId.value = null;
    isCancelModalOpen.value = false;
    cancelTarget.value = null;
  }
};

onMounted(() => {
  void loadReservations();
});
</script>
