<template>
  <div class="min-h-screen w-full bg-[#F9F6F0] text-[#1C241E] flex flex-col font-sans selection:bg-[#2D5A3F] selection:text-[#F9F6F0]">
    <!-- Header with Authentication & Branch Switcher -->
    <CatalogHeader 
      :branches="branches"
      :current-branch-id="currentBranchId"
      :active-portal="activePortal"
      :current-user="currentUser"
      :can-access-staff="canAccessStaff"
      :notifications="notifications"
      :unread-notifications-count="unreadNotificationsCount"
      @change-branch="handleChangeBranch"
      @navigate="handleNavigate"
      @open-login="openAuthModal({ tab: 'login' })"
      @logout="handleLogout"
      @mark-notification-read="handleMarkNotificationRead"
      @mark-all-notifications-read="handleMarkAllNotificationsRead"
    />

    <!-- Main Container -->
    <main class="flex-1 app-container py-5 sm:py-6">
      <!-- Portal 1: Vista de Clientes / Lectores -->
      <ReaderPortal 
        v-if="activePortal === 'reader'"
        :works="works"
        :branches="branches"
        :current-branch-id="currentBranchId"
        :search-query="searchQuery"
        :server-search-active="isServerSearchActive"
        :selected-branch="selectedBranch"
        :selected-status="selectedStatus"
        :active-subjects="activeSubjects"
        :ill-transfers="illTransfers"
        :active-in-transit-count="activeInTransitCount"
        :user-reservations="userReservations"
        :is-loading="isLoadingWorks"
        @update:searchQuery="searchQuery = $event"
        @update:selectedBranch="selectedBranch = $event"
        @update:selectedStatus="selectedStatus = $event"
        @toggle-subject="toggleSubjectFilter"
        @clear-filters="clearAllFilters"
        @open-work-detail="openWorkDetail"
        @open-ill-modal="openIllModal"
        @reserve-work="handleReserveWork"
        @cancel-reservation="handleCancelReservation"
      />

      <!-- Portal 2: Vista de Empleados / Personal (Protegida por Autenticación) -->
      <StaffPortal 
        v-else-if="activePortal === 'staff' && canAccessStaff"
        :works="works"
        :is-loading="isLoadingWorks"
        @openNewWorkModal="handleOpenNewWorkModal"
        @open-edit-modal="handleOpenEditModal"
        @open-wemi-modal="handleOpenWemiModal"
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
      <div class="app-container text-center text-xs text-[#4A584E]">
        Folium &copy; {{ new Date().getFullYear() }} — Sistema Integrado de Gestión Bibliotecaria Red Multi-Sede.
      </div>
    </footer>

    <!-- Auth Modal (Login & Reader Registration) -->
    <LoginModal 
      :is-open="isLoginModalOpen"
      :initial-tab="authModalTab"
      :context-message="authModalContext"
      :branches="branches"
      :default-branch-id="currentBranchId"
      @close="handleCloseAuthModal"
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
      @borrow-item="handleBorrowItemFromModal"
      @reserve-item="handleReserveFromModal"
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

    <!-- WEMI Sub-Entity & Batch Items Manager Modal (Cataloger / Admin Only) -->
    <WorkWemiManagerModal
      v-if="canManageCatalog"
      :is-open="isWemiManagerOpen"
      :work="managingWemiWork"
      :branches="branches"
      @close="isWemiManagerOpen = false"
      @catalog-updated="loadWorksFromApi"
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
import WorkWemiManagerModal from './components/WorkWemiManagerModal.vue';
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
    newPath.startsWith('/transfers') ||
    newPath.startsWith('/reservations')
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
const activeInTransitCount = ref(0);
const userReservations = ref([]);
const notifications = ref([]);
const unreadNotificationsCount = ref(0);

// Modals State
const isLoginModalOpen = ref(false);
const authModalTab = ref('login');
const authModalContext = ref('');
const pendingAuthAction = ref(null);
const isWorkDetailOpen = ref(false);
const selectedWork = ref({});
const isIllModalOpen = ref(false);
const illTargetData = ref(null);
const isNewWorkModalOpen = ref(false);
const isEditWorkModalOpen = ref(false);
const editingWork = ref(null);
const isWemiManagerOpen = ref(false);
const managingWemiWork = ref(null);

const addToast = (opts) => {
  toast.add(opts);
};

const STATUS_LABEL_TO_API = {
  'Disponible': 'available',
  'Prestado': 'loaned',
  'En Tránsito (ILL)': 'in_transit',
  'Reservado': 'reserved'
};

const deriveSummaryFromExpressions = (expressions = []) => {
  let availableCount = 0;
  let totalItemsCount = 0;
  let manifestationsCount = 0;
  const branchMap = new Map();

  expressions.forEach(expr => {
    const manifs = expr?.manifestations || [];
    manifestationsCount += manifs.length;
    manifs.forEach(manif => {
      (manif?.items || []).forEach(item => {
        totalItemsCount++;
        const s = String(item?.status || '').toLowerCase();
        if (s === 'available' || s === 'disponible') {
          availableCount++;
          const branchId = Number(item?.currentBranch?.id ?? item?.homeBranchId ?? 0);
          if (branchId > 0) {
            const existing = branchMap.get(branchId) || {
              branchId,
              branchName: item?.currentBranch?.name || `Sede #${branchId}`,
              availableCount: 0
            };
            existing.availableCount++;
            branchMap.set(branchId, existing);
          }
        }
      });
    });
  });

  return {
    availableCount,
    totalItemsCount,
    manifestationsCount,
    branchAvailability: Array.from(branchMap.values())
  };
};

const normalizeWork = (w) => {
  const expressions = w.expressions || [];
  const derived = expressions.length > 0 ? deriveSummaryFromExpressions(expressions) : null;
  const authorsArray = Array.isArray(w.authors)
    ? w.authors.map(a => (typeof a === 'string' ? a : a?.name)).filter(Boolean)
    : [];
  const subjectsArray = Array.isArray(w.subjects)
    ? w.subjects.map(s => (typeof s === 'string' ? s : s?.name)).filter(Boolean)
    : [];

  return {
    id: w.id,
    title: w.title,
    authors: authorsArray,
    author: authorsArray.join(', ') || 'Autor Intelectual',
    abstract: w.abstract || '',
    originalLanguage: w.originalLanguage || 'Español',
    dewey: w.dewey || null,
    nature: w.nature || 'Obra Literaria',
    primaryIsbn: w.primaryIsbn || null,
    subjects: subjectsArray,
    expressions,
    branchAvailability: Array.isArray(w.branchAvailability) ? w.branchAvailability : (derived?.branchAvailability ?? []),
    availableCount: typeof w.availableCount === 'number' ? w.availableCount : (derived?.availableCount ?? 0),
    totalItemsCount: typeof w.totalItemsCount === 'number' ? w.totalItemsCount : (derived?.totalItemsCount ?? 0),
    manifestationsCount: typeof w.manifestationsCount === 'number' ? w.manifestationsCount : (derived?.manifestationsCount ?? 0)
  };
};

const openAuthModal = ({ tab = 'login', message = '', pendingAction = null } = {}) => {
  authModalTab.value = tab;
  authModalContext.value = message;
  pendingAuthAction.value = pendingAction;
  isLoginModalOpen.value = true;
};

const handleCloseAuthModal = () => {
  isLoginModalOpen.value = false;
  authModalContext.value = '';
  pendingAuthAction.value = null;
};

const handleNavigate = (portal) => {
  if (portal === 'staff') {
    if (!currentUser.value) {
      openAuthModal({
        tab: 'login',
        message: 'Inicia sesión con tu cuenta de personal para acceder al panel de gestión.'
      });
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
      void router.push('/');
      return;
    }
    activePortal.value = 'staff';
    void router.push(getDefaultStaffRoute());
    return;
  }

  activePortal.value = 'reader';
  void router.push('/');
};

const handleLoginSuccess = async (payload) => {
  const user = payload.user || payload;
  const isNewRegistration = payload.status === 'created';
  authLogin(user, payload.token || null);

  if (user?.branch?.id) {
    currentBranchId.value = Number(user.branch.id);
  }

  await loadUserActivity();

  const resumeAction = pendingAuthAction.value;
  pendingAuthAction.value = null;
  authModalContext.value = '';

  if (canAccessStaff.value) {
    activePortal.value = 'staff';
    void router.push(getDefaultStaffRoute());
    addToast({
      title: 'Sesión Iniciada',
      message: `Bienvenido(a), ${user.name}. Has accedido al área de personal.`,
      type: 'success',
      tag: 'Autenticación'
    });
  } else {
    activePortal.value = 'reader';
    void router.push('/');
    addToast({
      title: isNewRegistration ? 'Cuenta de Lector Creada' : 'Sesión Iniciada',
      message: isNewRegistration
        ? `¡Bienvenido(a), ${user.name}! Ya puedes solicitar préstamos, reservas y traslados.`
        : `Bienvenido(a), ${user.name}. Estás navegando en el catálogo público como Lector.`,
      type: isNewRegistration ? 'success' : 'info',
      tag: 'Autenticación'
    });
  }

  if (typeof resumeAction === 'function') {
    await resumeAction();
  }
};

const handleLogout = async () => {
  try {
    await apiService.logout();
  } catch {
    // Even if token already expired server-side, clear local session cleanly
  } finally {
    authLogout();
    userReservations.value = [];
    notifications.value = [];
    unreadNotificationsCount.value = 0;
    activePortal.value = 'reader';
    void router.push('/');
    addToast({
      title: 'Sesión Finalizada',
      message: 'Has cerrado sesión correctamente.',
      type: 'info',
      tag: 'Autenticación'
    });
  }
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

const openWorkDetail = async (work) => {
  selectedWork.value = work;
  isWorkDetailOpen.value = true;
  try {
    const res = await apiService.getWorkById(work.id);
    if (res?.data) {
      selectedWork.value = normalizeWork(res.data);
    }
  } catch {
    addToast({
      title: 'Error de Carga',
      message: 'No se pudo cargar el detalle completo de la obra.',
      type: 'error',
      tag: 'Catálogo'
    });
  }
};

const findTransferableItemForWork = (work) => {
  let fallback = null;
  for (const expr of work?.expressions || []) {
    for (const manif of expr?.manifestations || []) {
      for (const item of manif?.items || []) {
        const status = String(item?.status || '').toLowerCase();
        if (status !== 'available' && status !== 'disponible') continue;
        const itemBranchId = Number(item?.currentBranch?.id ?? item?.homeBranchId ?? 0);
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

const openIllModal = async (work) => {
  if (!currentUser.value) {
    openAuthModal({
      tab: 'register',
      message: 'Crea tu cuenta de lector (con DNI) o inicia sesión para solicitar un traslado interbibliotecario.',
      pendingAction: () => openIllModal(work)
    });
    return;
  }

  let detailedWork = work;
  if (!Array.isArray(work?.expressions) || work.expressions.length === 0) {
    try {
      const res = await apiService.getWorkById(work.id);
      if (res?.data) {
        detailedWork = normalizeWork(res.data);
      }
    } catch {
      // Fallback to summary if detail lookup fails
    }
  }
  const match = findTransferableItemForWork(detailedWork);
  illTargetData.value = {
    work: detailedWork,
    item: match?.item || null,
    manifestation: match?.manifestation || null
  };
  isIllModalOpen.value = true;
};

const handleOpenIllFromModal = (data) => {
  if (!currentUser.value) {
    isWorkDetailOpen.value = false;
    openAuthModal({
      tab: 'register',
      message: 'Crea tu cuenta de lector (con DNI) o inicia sesión para solicitar un traslado interbibliotecario.',
      pendingAction: () => {
        illTargetData.value = data;
        isIllModalOpen.value = true;
      }
    });
    return;
  }
  illTargetData.value = data;
  isIllModalOpen.value = true;
};

const handleConfirmIllTransfer = async (transferPayload) => {
  if (!currentUser.value) {
    transferPayload.onDone?.();
    isIllModalOpen.value = false;
    openAuthModal({
      tab: 'register',
      message: 'Crea tu cuenta de lector (con DNI) o inicia sesión para solicitar un traslado interbibliotecario.'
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
      workTitle: created.workTitle || transferPayload.work?.title || 'Obra Solicitada',
      originBranch: created.originBranch?.name || transferPayload.originBranch,
      targetBranch: created.destinationBranch?.name || transferPayload.targetBranch,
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

const loadUserActivity = async () => {
  if (!currentUser.value) {
    userReservations.value = [];
    notifications.value = [];
    unreadNotificationsCount.value = 0;
    return;
  }

  try {
    const [resResponse, notifResponse] = await Promise.all([
      apiService.getReservations({ status: 'active', scope: 'mine' }),
      apiService.getNotifications()
    ]);

    userReservations.value = Array.isArray(resResponse?.data) ? resResponse.data : [];
    notifications.value = Array.isArray(notifResponse?.data) ? notifResponse.data : [];
    unreadNotificationsCount.value = Number(notifResponse?.unreadCount || 0);
  } catch {
    // Preserve UI silently if user session expired
  }
};

const handleMarkNotificationRead = async (notificationId) => {
  try {
    await apiService.markNotificationRead(notificationId);
    const target = notifications.value.find(n => n.id === notificationId);
    if (target && !target.isRead) {
      target.isRead = true;
      unreadNotificationsCount.value = Math.max(0, unreadNotificationsCount.value - 1);
    }
  } catch {
    // Ignore transient errors
  }
};

const handleMarkAllNotificationsRead = async () => {
  try {
    await apiService.markAllNotificationsRead();
    notifications.value.forEach(n => { n.isRead = true; });
    unreadNotificationsCount.value = 0;
  } catch {
    // Ignore transient errors
  }
};

const handleReserveWork = async (work) => {
  if (!currentUser.value) {
    isWorkDetailOpen.value = false;
    openAuthModal({
      tab: 'register',
      message: 'Crea tu cuenta de lector (con DNI) o inicia sesión para reservar esta obra en la cola.',
      pendingAction: () => handleReserveWork(work)
    });
    return;
  }

  try {
    const res = await apiService.createReservation({
      work_id: Number(work.id),
      pickup_branch_id: Number(currentBranchId.value)
    });

    const created = res?.data;
    const position = created?.queuePosition || 1;
    addToast({
      title: `Reserva Registrada (Turno #${position})`,
      message: `Has ingresado a la cola de "${work.title}". Te notificaremos en tu bandeja cuando se devuelva un ejemplar.`,
      type: 'success',
      tag: 'Reservas'
    });

    await loadUserActivity();
  } catch (err) {
    const validationError = err?.data?.errors
      ? Object.values(err.data.errors).flat()[0]
      : null;
    addToast({
      title: 'No se pudo Registrar Reserva',
      message: err?.data?.message || validationError || err?.message || 'Ocurrió un error al registrar tu reserva.',
      type: 'error',
      tag: 'Reservas'
    });
  }
};

const handleCancelReservation = async (reservation) => {
  if (!reservation?.id) return;
  try {
    await apiService.cancelReservation(reservation.id);
    addToast({
      title: 'Reserva Cancelada',
      message: `Has cancelado tu reserva de "${reservation.work?.title || `Obra #${reservation.work?.id}`}".`,
      type: 'info',
      tag: 'Reservas'
    });
    await Promise.all([loadUserActivity(), loadWorksFromApi()]);
  } catch (err) {
    addToast({
      title: 'Error al Cancelar',
      message: err?.data?.message || err?.message || 'No fue posible cancelar la reserva.',
      type: 'error',
      tag: 'Reservas'
    });
  }
};

const handleReserveFromModal = async (payload) => {
  const work = payload?.work || selectedWork.value;
  if (!work?.id) return;
  await handleReserveWork(work);
};

const handleBorrowItemFromModal = (payload) => {
  const item = payload?.item || payload;
  const barcode = item?.barcode;

  if (!currentUser.value) {
    isWorkDetailOpen.value = false;
    openAuthModal({
      tab: 'register',
      message: 'Para solicitar el préstamo de un libro necesitas registrarte como lector con tu DNI.',
      pendingAction: () => handleBorrowItemFromModal(payload)
    });
    return;
  }

  if (canAccess(['admin', 'librarian', 'network_librarian'])) {
    isWorkDetailOpen.value = false;
    activePortal.value = 'staff';
    void router.push('/circulation');
    addToast({
      title: 'Ejemplar Listo para Préstamo',
      message: barcode
        ? `Escanea o ingresa el código ${barcode} en el mostrador de Circulación.`
        : 'Dirígete al mostrador de Circulación para registrar el préstamo.',
      type: 'info',
      tag: 'Circulación'
    });
    return;
  }

  const readerDni = currentUser.value?.dni;
  addToast({
    title: 'Disponible en Mostrador',
    message: barcode
      ? `Presenta el código ${barcode}${readerDni ? ` y tu DNI (${readerDni})` : ' y tu DNI'} en el mostrador de tu sede para retirar el ejemplar.`
      : 'Acércate al mostrador de tu sede con tu DNI para retirar el ejemplar.',
    type: 'info',
    tag: 'Préstamo Local'
  });
};

const isLoadingWorks = ref(true);
const isServerSearchActive = ref(false);
let searchDebounceTimer = null;
let latestWorksRequestSeq = 0;

const loadWorksFromApi = async () => {
  const requestSeq = ++latestWorksRequestSeq;
  isLoadingWorks.value = true;
  try {
    const queryParams = {};
    const trimmedQuery = searchQuery.value.trim();
    if (trimmedQuery !== '') {
      queryParams.q = trimmedQuery;
    }
    const apiStatus = STATUS_LABEL_TO_API[selectedStatus.value];
    if (apiStatus) {
      queryParams.status = apiStatus;
    }

    const res = await apiService.getWorks(queryParams);
    if (requestSeq !== latestWorksRequestSeq) {
      return;
    }

    if (res.data) {
      works.value = res.data.map(normalizeWork);
    } else {
      works.value = [];
    }
    isServerSearchActive.value = trimmedQuery !== '';

    if (typeof res?.meta?.activeInTransitCount === 'number') {
      activeInTransitCount.value = res.meta.activeInTransitCount;
    }

    if (branches.value.length === 0) {
      const branchRes = await apiService.getBranches();
      if (branchRes.data) {
        branches.value = branchRes.data;
      }
    }
  } catch {
    if (requestSeq !== latestWorksRequestSeq) {
      return;
    }
    works.value = [];
    if (branches.value.length === 0) {
      branches.value = [];
    }
  } finally {
    if (requestSeq === latestWorksRequestSeq) {
      isLoadingWorks.value = false;
    }
  }
};

watch(selectedStatus, () => {
  void loadWorksFromApi();
});

watch(searchQuery, () => {
  if (searchDebounceTimer) {
    clearTimeout(searchDebounceTimer);
  }
  searchDebounceTimer = setTimeout(() => {
    void loadWorksFromApi();
  }, 220);
});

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
      message: err?.data?.message || 'No fue posible registrar la obra en el catálogo.',
      type: 'error',
      tag: 'Catalogación'
    });
  } finally {
    isNewWorkModalOpen.value = false;
  }
};

const handleOpenWemiModal = (work) => {
  if (!canManageCatalog.value) {
    addToast({
      title: 'Acceso Denegado',
      message: 'Solo personal de catalogación o administración puede gestionar ediciones y ejemplares.',
      type: 'error',
      tag: 'Seguridad'
    });
    return;
  }
  managingWemiWork.value = work;
  isWemiManagerOpen.value = true;
};

const handleOpenEditModal = async (work) => {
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
  if (!work?.abstract) {
    try {
      const res = await apiService.getWorkById(work.id);
      if (res?.data) {
        editingWork.value = normalizeWork(res.data);
      }
    } catch {
      // Keep summary fields if detail fetch fails
    }
  }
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
      message: err?.data?.message || 'No se pudieron actualizar los cambios de la obra.',
      type: 'error',
      tag: 'Catalogación'
    });
  } finally {
    isEditWorkModalOpen.value = false;
  }
};

const handleDeleteWork = async (workId) => {
  if (!canManageCatalog.value) return;
  const targetWork = works.value.find(w => w.id === workId);
  const workLabel = targetWork?.title ? `"${targetWork.title}"` : 'seleccionada';
  try {
    await apiService.deleteWork(workId);
    works.value = works.value.filter(w => w.id !== workId);
    addToast({
      title: 'Obra Eliminada',
      message: `La obra ${workLabel} ha sido eliminada del catálogo.`,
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
    const dueDate = res?.data?.dueDate;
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
    const suspensionNote = data.suspensionApplied && data.suspendedUntil
      ? ` Se aplicó suspensión por ${data.overdueDays} día(s) de atraso.`
      : '';

    if (data.repatriationRequired) {
      addToast({
        title: 'Devolución con Repatriación (ILL)',
        message: `El ejemplar ${barcode} fue cerrado y marcado en tránsito hacia su sede de origen.${suspensionNote}`,
        type: 'ill',
        tag: 'Repatriación'
      });
    } else if (data.assignedReservation) {
      const holderName = data.assignedReservation.borrower?.name || 'lector en espera';
      addToast({
        title: 'Retener en Mostrador (Reserva)',
        message: `El ejemplar ${barcode} fue asignado automáticamente a ${holderName} (notificación enviada).${suspensionNote}`,
        type: 'ill',
        tag: 'Reserva Asignada'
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
    await Promise.all([loadWorksFromApi(), loadUserActivity()]);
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
  void loadWorksFromApi();
  void loadUserActivity();
});
</script>
