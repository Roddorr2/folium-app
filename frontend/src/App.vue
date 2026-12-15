<template>
  <div class="min-h-screen w-full bg-[#F9F6F0] text-[#1C241E] flex flex-col font-sans selection:bg-[#2D5A3F] selection:text-[#F9F6F0]">
    <!-- Header with Authentication & Branch Switcher -->
    <CatalogHeader 
      :branches="branches"
      :current-branch-id="currentBranchId"
      :active-portal="activePortal"
      :current-user="currentUser"
      :can-access-staff="canAccessStaff"
      @change-branch="handleChangeBranch"
      @navigate="handleNavigate"
      @open-login="isLoginModalOpen = true"
      @logout="handleLogout"
    />

    <!-- Main Container -->
    <main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-8">
      <!-- Portal 1: Vista de Clientes / Lectores -->
      <ReaderPortal 
        v-if="activePortal === 'reader'"
        :works="works"
        :branches="branches"
        :current-branch-id="currentBranchId"
        :search-query="searchQuery"
        :selected-branch="selectedBranch"
        :selected-status="selectedStatus"
        :active-subjects="activeSubjects"
        :ill-transfers="illTransfers"
        :is-loading="isLoadingWorks"
        @update:searchQuery="searchQuery = $event"
        @update:selectedBranch="selectedBranch = $event"
        @update:selectedStatus="selectedStatus = $event"
        @toggle-subject="toggleSubjectFilter"
        @clear-filters="clearAllFilters"
        @open-work-detail="openWorkDetail"
        @open-ill-modal="openIllModal"
        @notify-availability="handleNotifyAvailability"
      />

      <!-- Portal 2: Vista de Empleados / Personal (Protegida por Autenticación) -->
      <StaffPortal 
        v-else-if="activePortal === 'staff' && canAccessStaff"
        :works="works"
        :is-loading="isLoadingWorks"
        @openNewWorkModal="handleOpenNewWorkModal"
        @open-edit-modal="handleOpenEditModal"
        @delete-work="handleDeleteWork"
        @processLoan="handleProcessLoan"
        @processReturn="handleProcessReturn"
        @transfer-received="loadWorksFromApi"
      />

      <!-- Portal 3: Acceso Denegado (403 RBAC) -->
      <Forbidden403 v-else />
    </main>

    <!-- Footer -->
    <footer class="border-t border-[#E3DAC9] bg-[#F3EFE6] py-6 mt-12">
      <div class="max-w-7xl mx-auto px-4 text-center text-xs text-[#4A584E]">
        Folium &copy; {{ new Date().getFullYear() }} — Sistema Integrado de Gestión Bibliotecaria Red Multi-Sede.
      </div>
    </footer>

    <!-- Staff Login Modal -->
    <LoginModal 
      :is-open="isLoginModalOpen"
      @close="isLoginModalOpen = false"
      @login-success="handleLoginSuccess"
    />

    <!-- WEMI Work Detail Modal -->
    <WemiWorkDetailModal 
      :is-open="isWorkDetailOpen"
      :work="selectedWork"
      :branches="branches"
      :current-branch-id="currentBranchId"
      @close="isWorkDetailOpen = false"
      @request-ill="handleOpenIllFromModal"
    />

    <!-- Interlibrary Loan (ILL) Modal -->
    <IllTransferModal 
      :is-open="isIllModalOpen"
      :target-data="illTargetData"
      :branches="branches"
      :current-branch-id="currentBranchId"
      @close="isIllModalOpen = false"
      @confirm-transfer="handleConfirmIllTransfer"
    />

    <!-- New Work Cataloging Modal for Staff (Cataloger / Admin Only) -->
    <NewWorkModal 
      v-if="canManageCatalog"
      :is-open="isNewWorkModalOpen"
      :branches="branches"
      @close="isNewWorkModalOpen = false"
      @create-work="handleCreateNewWork"
    />

    <!-- Edit Work Cataloging Modal for Staff (Cataloger / Admin Only) -->
    <EditWorkModal 
      v-if="canManageCatalog"
      :is-open="isEditWorkModalOpen"
      :work="editingWork"
      @close="isEditWorkModalOpen = false"
      @update-work="handleUpdateWork"
    />

    <!-- Paper Toast Notifications -->
    <PaperToast />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue';
import { apiService } from './services/api';

import CatalogHeader from './components/CatalogHeader.vue';
import ReaderPortal from './views/ReaderPortal.vue';
import StaffPortal from './views/StaffPortal.vue';
import Forbidden403 from './views/Forbidden403.vue';
import LoginModal from './components/LoginModal.vue';
import WemiWorkDetailModal from './components/WemiWorkDetailModal.vue';
import IllTransferModal from './components/IllTransferModal.vue';
import NewWorkModal from './components/NewWorkModal.vue';
import EditWorkModal from './components/EditWorkModal.vue';
import PaperToast from './components/PaperToast.vue';

import { useRouter, useRoute } from 'vue-router';
import { useAuth } from './composables/useAuth';
import { useToast } from './composables/useToast';

const STAFF_ROLES = ['admin', 'cataloger', 'librarian', 'network_librarian'];
const CATALOG_ROLES = ['admin', 'cataloger'];

const router = useRouter();
const route = useRoute();
const { currentUser, userRole, canAccess, login: authLogin, logout: authLogout } = useAuth();
const toast = useToast();

const canAccessStaff = computed(() => canAccess(STAFF_ROLES));
const canManageCatalog = computed(() => canAccess(CATALOG_ROLES));

const getDefaultStaffRoute = () => {
  if (userRole.value === 'cataloger') return '/catalog/manage';
  if (userRole.value === 'network_librarian') return '/staff';
  return '/staff';
};

const activePortal = ref('reader');

watch([() => route.path, canAccessStaff], ([newPath, hasStaffAccess]) => {
  if (newPath === '/403') {
    activePortal.value = 'forbidden';
  } else if (
    newPath.startsWith('/staff') ||
    newPath.startsWith('/circulation') ||
    newPath.startsWith('/admin') ||
    newPath.startsWith('/catalog') ||
    newPath.startsWith('/transfers')
  ) {
    activePortal.value = hasStaffAccess ? 'staff' : 'forbidden';
  } else {
    activePortal.value = 'reader';
  }
}, { immediate: true });
const branches = ref([]);
const currentBranchId = ref(1);
const works = ref([]);
const searchQuery = ref('');
const selectedBranch = ref('all');
const selectedStatus = ref('all');
const activeSubjects = ref([]);
const illTransfers = ref([]);

// Modals State
const isLoginModalOpen = ref(false);
const isWorkDetailOpen = ref(false);
const selectedWork = ref({});
const isIllModalOpen = ref(false);
const illTargetData = ref(null);
const isNewWorkModalOpen = ref(false);
const isEditWorkModalOpen = ref(false);
const editingWork = ref(null);

const addToast = (opts) => {
  toast.add(opts);
};

const computeAvailableCount = (expressions = []) => {
  let count = 0;
  expressions.forEach(expr => {
    expr.manifestations?.forEach(manif => {
      manif.items?.forEach(item => {
        const s = String(item?.status || '').toLowerCase();
        if (s === 'available' || s === 'disponible') {
          count++;
        }
      });
    });
  });
  return count;
};

const normalizeWork = (w) => {
  const expressions = w.expressions || [];
  return {
    id: w.id,
    title: w.title,
    author: w.author || w.authors?.map(a => a.name ?? a).join(', ') || 'Autor Intelectual',
    abstract: w.abstract || 'Resumen de obra catalogada.',
    originalLanguage: w.originalLanguage || w.original_language || 'Español',
    dewey: w.dewey || null,
    nature: w.nature || 'Obra Literaria',
    subjects: w.subjects?.map(s => s.name ?? s) || ['Literatura'],
    expressions,
    branches: w.branches || [],
    availableCount: typeof w.availableCount === 'number' ? w.availableCount : computeAvailableCount(expressions)
  };
};

const handleNavigate = (portal) => {
  if (portal === 'staff') {
    if (!currentUser.value) {
      isLoginModalOpen.value = true;
      return;
    }
    if (!canAccessStaff.value) {
      addToast({
        title: 'Acceso Restringido',
        message: 'Tu perfil de Lector no cuenta con permisos para acceder al área de personal.',
        type: 'error',
        tag: 'Seguridad'
      });
      activePortal.value = 'reader';
      router.push('/');
      return;
    }
    activePortal.value = 'staff';
    router.push(getDefaultStaffRoute());
    return;
  }

  activePortal.value = 'reader';
  router.push('/');
};

const handleLoginSuccess = (payload) => {
  const user = payload.user || payload;
  authLogin(user, payload.token || null);

  if (canAccessStaff.value) {
    activePortal.value = 'staff';
    router.push(getDefaultStaffRoute());
    addToast({
      title: 'Sesión Iniciada',
      message: `Bienvenido(a), ${user.name}. Has accedido al área de personal.`,
      type: 'success',
      tag: 'Autenticación'
    });
  } else {
    activePortal.value = 'reader';
    router.push('/');
    addToast({
      title: 'Sesión Iniciada',
      message: `Bienvenido(a), ${user.name}. Estás navegando en el catálogo público como Lector.`,
      type: 'info',
      tag: 'Autenticación'
    });
  }
};

const handleLogout = () => {
  authLogout();
  activePortal.value = 'reader';
  router.push('/');
  addToast({
    title: 'Sesión Finalizada',
    message: 'Has salido del área de personal. Retornando al catálogo público.',
    type: 'info',
    tag: 'Autenticación'
  });
};

const handleChangeBranch = (branchId) => {
  currentBranchId.value = branchId;
  const branchObj = branches.value.find(b => b.id === branchId);
  if (branchObj) {
    addToast({
      title: 'Sede Preferida Cambiada',
      message: `Has fijado tu contexto a ${branchObj.name}.`,
      type: 'success',
      tag: 'Sede'
    });
  }
};

const toggleSubjectFilter = (subject) => {
  if (activeSubjects.value.includes(subject)) {
    activeSubjects.value = activeSubjects.value.filter(s => s !== subject);
  } else {
    activeSubjects.value.push(subject);
  }
};

const clearAllFilters = () => {
  searchQuery.value = '';
  selectedBranch.value = 'all';
  selectedStatus.value = 'all';
  activeSubjects.value = [];
};

const openWorkDetail = (work) => {
  selectedWork.value = work;
  isWorkDetailOpen.value = true;
};

const findTransferableItemForWork = (work) => {
  let fallback = null;
  for (const expr of work?.expressions || []) {
    for (const manif of expr?.manifestations || []) {
      for (const item of manif?.items || []) {
        const status = String(item?.status || '').toLowerCase();
        if (status !== 'available' && status !== 'disponible') continue;
        const itemBranchId = Number(item?.current_branch_id ?? item?.branch_id ?? item?.branchId ?? item?.home_branch_id ?? 0);
        if (itemBranchId && itemBranchId !== Number(currentBranchId.value)) {
          return { item, manifestation: manif };
        }
        if (!fallback) {
          fallback = { item, manifestation: manif };
        }
      }
    }
  }
  return fallback;
};

const openIllModal = (work) => {
  const match = findTransferableItemForWork(work);
  illTargetData.value = {
    work,
    item: match?.item || null,
    manifestation: match?.manifestation || null
  };
  isIllModalOpen.value = true;
};

const handleOpenIllFromModal = (data) => {
  illTargetData.value = data;
  isIllModalOpen.value = true;
};

const handleConfirmIllTransfer = async (transferPayload) => {
  if (!currentUser.value) {
    transferPayload.onDone?.();
    isIllModalOpen.value = false;
    isLoginModalOpen.value = true;
    addToast({
      title: 'Inicio de Sesión Requerido',
      message: 'Inicia sesión para solicitar un traslado interbibliotecario.',
      type: 'info',
      tag: 'Transferencia'
    });
    return;
  }

  const itemId = transferPayload.itemId || transferPayload.item?.id;
  const destinationBranchId = transferPayload.destinationBranchId || currentBranchId.value;
  if (!itemId) {
    transferPayload.onDone?.();
    addToast({
      title: 'Sin Ejemplar Disponible',
      message: 'No se encontró un ejemplar físico disponible para solicitar el traslado.',
      type: 'error',
      tag: 'Transferencia'
    });
    return;
  }

  try {
    const res = await apiService.createTransfer({
      item_id: Number(itemId),
      origin_branch_id: transferPayload.originBranchId ? Number(transferPayload.originBranchId) : undefined,
      destination_branch_id: Number(destinationBranchId),
      reason: transferPayload.note || undefined
    });

    const created = res?.data || {};
    const trackingCode = `ILL-#${created.id ?? 'NEW'}`;
    illTransfers.value.unshift({
      id: created.id || Date.now(),
      trackingCode,
      workTitle: created.work_title || transferPayload.work?.title || 'Obra Solicitada',
      originBranch: created.origin_branch_name || transferPayload.originBranch,
      targetBranch: created.destination_branch_name || transferPayload.targetBranch,
      date: 'Justo ahora'
    });

    addToast({
      title: `Traslado Solicitado (${trackingCode})`,
      message: res?.message || 'Despacho programado hacia la sede seleccionada.',
      type: 'ill',
      tag: 'Transferencia'
    });

    transferPayload.onSuccess?.();
    isIllModalOpen.value = false;
    await loadWorksFromApi();
  } catch (err) {
    const validationErrors = err?.data?.errors
      ? Object.values(err.data.errors).flat()[0]
      : null;
    addToast({
      title: 'Error en Solicitud ILL',
      message: err?.data?.message || validationErrors || err?.message || 'No fue posible registrar la transferencia.',
      type: 'error',
      tag: 'Transferencia'
    });
  } finally {
    transferPayload.onDone?.();
  }
};

const handleNotifyAvailability = (payload) => {
  const work = payload.work || payload;
  const isSubscribed = payload.subscribed !== undefined ? payload.subscribed : true;

  if (isSubscribed) {
    addToast({
      title: 'Alerta de Disponibilidad Activada',
      message: `Te notificaremos por correo apenas existan ejemplares disponibles de "${work.title}".`,
      type: 'success',
      tag: 'Disponibilidad'
    });
  } else {
    addToast({
      title: 'Alerta Cancelada',
      message: `Has cancelado la suscripción de disponibilidad para "${work.title}".`,
      type: 'info',
      tag: 'Disponibilidad'
    });
  }
};

const isLoadingWorks = ref(true);

const loadWorksFromApi = async () => {
  isLoadingWorks.value = true;
  try {
    const res = await apiService.getWorks();
    if (res.data) {
      works.value = res.data.map(normalizeWork);
    } else {
      works.value = [];
    }

    const branchRes = await apiService.getBranches();
    if (branchRes.data) {
      branches.value = branchRes.data;
    }
  } catch {
    works.value = [];
    branches.value = [];
  } finally {
    isLoadingWorks.value = false;
  }
};

const handleOpenNewWorkModal = () => {
  if (!canManageCatalog.value) {
    addToast({
      title: 'Acceso Denegado',
      message: 'Solo personal de catalogación o administración puede registrar obras.',
      type: 'error',
      tag: 'Seguridad'
    });
    return;
  }
  isNewWorkModalOpen.value = true;
};

const handleCreateNewWork = async (newWorkData) => {
  if (!canManageCatalog.value) return;
  try {
    const res = await apiService.createWork(newWorkData);
    if (res.data) {
      works.value.unshift(normalizeWork(res.data));
      addToast({
        title: 'Obra Catalogada',
        message: `"${newWorkData.title}" ha sido registrada.`,
        type: 'success',
        tag: 'Catalogación'
      });
    }
  } catch (err) {
    addToast({
      title: 'Error de Catalogación',
      message: err?.data?.message || 'No fue posible registrar la obra en la base de datos.',
      type: 'error',
      tag: 'Catalogación'
    });
  } finally {
    isNewWorkModalOpen.value = false;
  }
};

const handleOpenEditModal = (work) => {
  if (!canManageCatalog.value) {
    addToast({
      title: 'Acceso Denegado',
      message: 'Solo personal de catalogación o administración puede editar obras.',
      type: 'error',
      tag: 'Seguridad'
    });
    return;
  }
  editingWork.value = work;
  isEditWorkModalOpen.value = true;
};

const handleUpdateWork = async ({ id, updatedData }) => {
  if (!canManageCatalog.value) return;
  try {
    const res = await apiService.updateWork(id, updatedData);
    const idx = works.value.findIndex(w => w.id === id);
    if (idx !== -1) {
      if (res?.data) {
        works.value[idx] = normalizeWork(res.data);
      } else {
        works.value[idx].title = updatedData.title;
        works.value[idx].author = updatedData.author;
        works.value[idx].dewey = updatedData.dewey;
        works.value[idx].abstract = updatedData.abstract;
        works.value[idx].originalLanguage = updatedData.original_language;
      }
    }
    addToast({
      title: 'Obra Actualizada',
      message: `Los cambios para "${updatedData.title}" fueron guardados correctamente.`,
      type: 'success',
      tag: 'Catalogación'
    });
  } catch (err) {
    addToast({
      title: 'Error al Guardar',
      message: err?.data?.message || 'No se pudieron actualizar los cambios en la base de datos.',
      type: 'error',
      tag: 'Catalogación'
    });
  } finally {
    isEditWorkModalOpen.value = false;
  }
};

const handleDeleteWork = async (workId) => {
  if (!canManageCatalog.value) return;
  try {
    await apiService.deleteWork(workId);
    works.value = works.value.filter(w => w.id !== workId);
    addToast({
      title: 'Obra Eliminada',
      message: `La obra #${workId} ha sido eliminada del catálogo.`,
      type: 'info',
      tag: 'Catalogación'
    });
  } catch (err) {
    addToast({
      title: 'Error al Eliminar',
      message: err?.data?.message || 'No se pudo eliminar la obra seleccionada.',
      type: 'error',
      tag: 'Catalogación'
    });
  }
};

const handleProcessLoan = async ({ barcode, borrowerIdentifier, onSuccess, onDone }) => {
  try {
    const res = await apiService.createLoan({
      barcode,
      borrower_identifier: borrowerIdentifier
    });
    const dueDate = res?.data?.due_date;
    const borrowerName = res?.data?.borrower?.name;
    const borrowerSuffix = borrowerName ? ` a ${borrowerName}` : '';
    addToast({
      title: 'Préstamo Registrado',
      message: dueDate
        ? `El ejemplar ${barcode} ha sido prestado${borrowerSuffix} exitosamente (vence el ${dueDate}).`
        : `El ejemplar ${barcode} ha sido prestado${borrowerSuffix} exitosamente.`,
      type: 'success',
      tag: 'Circulación'
    });
    onSuccess?.();
    await loadWorksFromApi();
  } catch (err) {
    const validationErrors = err?.data?.errors
      ? Object.values(err.data.errors).flat()[0]
      : null;
    addToast({
      title: 'Error de Circulación',
      message: err?.data?.message || validationErrors || err?.message || 'No fue posible registrar el préstamo.',
      type: 'error',
      tag: 'Circulación'
    });
  } finally {
    onDone?.();
  }
};

const handleProcessReturn = async ({ barcode, onSuccess, onDone }) => {
  try {
    const payload = { barcode };
    if (userRole.value === 'admin' || userRole.value === 'network_librarian') {
      payload.receiving_branch_id = currentBranchId.value;
    }

    const res = await apiService.returnLoan(payload);
    const data = res?.data || {};
    const suspensionNote = data.suspension_applied && data.suspended_until
      ? ` Se aplicó suspensión por ${data.overdue_days} día(s) de atraso.`
      : '';

    if (data.repatriation_required) {
      addToast({
        title: 'Devolución con Repatriación (ILL)',
        message: `El ejemplar ${barcode} fue cerrado y marcado en tránsito hacia su sede de origen.${suspensionNote}`,
        type: 'ill',
        tag: 'Repatriación'
      });
    } else {
      addToast({
        title: 'Devolución Confirmada',
        message: `El ejemplar ${barcode} ha sido recibido e ingresado al estante.${suspensionNote}`,
        type: 'success',
        tag: 'Circulación'
      });
    }

    onSuccess?.();
    await loadWorksFromApi();
  } catch (err) {
    const validationErrors = err?.data?.errors
      ? Object.values(err.data.errors).flat()[0]
      : null;
    addToast({
      title: 'Error al Devolver',
      message: err?.data?.message || validationErrors || err?.message || 'No fue posible confirmar la devolución.',
      type: 'error',
      tag: 'Circulación'
    });
  } finally {
    onDone?.();
  }
};

onMounted(() => {
  loadWorksFromApi();
});
</script>
