<template>
  <nav
    aria-label="Navegación de módulos de personal"
    class="paper-card p-1.5 sm:p-2 rounded-2xl border border-[#E3DAC9] shadow-xs"
  >
    <!--
      Mobile (< sm): single-line horizontal scroll with all visible tabs inline + edge fade masks.
      sm+: Priority+ single-line bar (never wraps) with 4 primary tabs inline and admin tools grouped in "Más".
    -->
    <div
      class="staff-tabs flex items-center gap-1.5 sm:gap-2 flex-nowrap overflow-x-auto sm:overflow-visible whitespace-nowrap no-scrollbar py-0.5"
      aria-label="Módulos del portal de empleados"
    >
      <!-- Primary operational tabs (always inline) -->
      <button
        v-for="tab in primaryTabs"
        :key="tab.id"
        type="button"
        :aria-current="activeModule === tab.id ? 'page' : undefined"
        :aria-label="tab.ariaLabel"
        @click="selectTab(tab.id)"
        :class="tabButtonClass(activeModule === tab.id)"
      >
        <component :is="tab.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
        <span class="lg:hidden">{{ tab.shortLabel }}</span>
        <span class="hidden lg:inline">{{ tab.label }}</span>
      </button>

      <!-- Mobile (< sm) inline overflow tabs inside the horizontal scroller -->
      <template v-if="overflowTabs.length > 0">
        <span
          v-if="primaryTabs.length > 0"
          class="sm:hidden w-px h-6 bg-[#D8CEBC] mx-0.5 shrink-0"
          aria-hidden="true"
        ></span>

        <button
          v-for="tab in overflowTabs"
          :key="'mobile-' + tab.id"
          type="button"
          :aria-current="activeModule === tab.id ? 'page' : undefined"
          :aria-label="tab.ariaLabel"
          @click="selectTab(tab.id)"
          :class="['sm:hidden', tabButtonClass(activeModule === tab.id)]"
        >
          <component :is="tab.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
          <span>{{ tab.shortLabel }}</span>
        </button>
      </template>

      <!-- Desktop / Tablet (sm+) Priority+ overflow dropdown -->
      <template v-if="overflowTabs.length > 0">
        <span
          v-if="primaryTabs.length > 0"
          class="hidden sm:block w-px h-6 bg-[#D8CEBC] mx-0.5 shrink-0"
          aria-hidden="true"
        ></span>

        <div
          ref="dropdownRef"
          class="hidden sm:block relative shrink-0"
          @focusout="handleFocusOut"
        >
          <button
            ref="triggerRef"
            type="button"
            :aria-expanded="isMoreOpen"
            aria-controls="staff-nav-more-menu"
            :aria-current="activeOverflowTab ? 'page' : undefined"
            :aria-label="activeOverflowTab ? `${activeOverflowTab.label} (Más módulos)` : 'Más módulos de administración'"
            @click="toggleMoreMenu"
            @keydown.escape.stop="closeMoreMenu(true)"
            :class="tabButtonClass(Boolean(activeOverflowTab))"
          >
            <component
              v-if="activeOverflowTab"
              :is="activeOverflowTab.icon"
              class="w-4 h-4 shrink-0"
              aria-hidden="true"
            />
            <template v-if="activeOverflowTab">
              <span class="lg:hidden">{{ activeOverflowTab.shortLabel }}</span>
              <span class="hidden lg:inline">{{ activeOverflowTab.label }}</span>
            </template>
            <span v-else>Más</span>
            <ChevronDown
              :class="['w-3.5 h-3.5 shrink-0 transition-transform duration-150 motion-reduce:transition-none', isMoreOpen ? 'rotate-180' : '']"
              aria-hidden="true"
            />
          </button>

          <ul
            v-show="isMoreOpen"
            id="staff-nav-more-menu"
            class="absolute right-0 top-full mt-2 min-w-[210px] rounded-xl bg-[#FAF7F0] border border-[#D8CEBC] shadow-lg p-1.5 z-40 space-y-0.5"
            @keydown.escape.stop="closeMoreMenu(true)"
          >
            <li v-for="tab in overflowTabs" :key="'more-' + tab.id">
              <button
                type="button"
                :aria-current="activeModule === tab.id ? 'page' : undefined"
                :aria-label="tab.ariaLabel"
                @click="selectTab(tab.id)"
                :class="activeModule === tab.id
                  ? 'bg-[#E9F2EB] text-[#2D5A3F] font-bold'
                  : 'text-[#4A584E] font-medium hover:bg-[#EBE5D8]/70 hover:text-[#1C241E]'"
                class="w-full px-3 py-2 min-h-[40px] rounded-lg text-xs transition-colors flex items-center justify-between gap-2 text-left whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
              >
                <span class="flex items-center gap-2 min-w-0">
                  <component :is="tab.icon" class="w-4 h-4 shrink-0" aria-hidden="true" />
                  <span>{{ tab.label }}</span>
                </span>
                <Check
                  v-if="activeModule === tab.id"
                  class="w-3.5 h-3.5 shrink-0 text-[#2D5A3F]"
                  aria-hidden="true"
                />
              </button>
            </li>
          </ul>
        </div>
      </template>
    </div>
  </nav>
</template>

<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue';
import { BookOpen, ArrowRightLeft, Truck, Bookmark, Building2, Users, ChevronDown, Check } from 'lucide-vue-next';
import { useAuth } from '../composables/useAuth';

const props = defineProps({
  activeModule: { type: String, default: 'cataloging' }
});

const emit = defineEmits(['select-module']);

const { userRole, canAccess } = useAuth();

const PRIMARY_TABS = [
  { id: 'cataloging', label: 'Catalogación Bibliográfica', shortLabel: 'Catalogación', icon: BookOpen, ariaLabel: 'Módulo de Catalogación Bibliográfica', roles: ['admin', 'cataloger'] },
  { id: 'circulation', label: 'Circulación & Préstamos', shortLabel: 'Circulación', icon: ArrowRightLeft, ariaLabel: 'Módulo de Circulación y Préstamos', roles: ['admin', 'librarian', 'network_librarian'] },
  { id: 'transfers', label: 'Transferencias ILL', shortLabel: 'Transferencias', icon: Truck, ariaLabel: 'Módulo de Transferencias Interbibliotecarias ILL', roles: ['admin', 'network_librarian', 'librarian'] },
  { id: 'reservations', label: 'Reservas', shortLabel: 'Reservas', icon: Bookmark, ariaLabel: 'Módulo de Reservas y Cola', roles: ['admin', 'network_librarian', 'librarian'] }
];

const OVERFLOW_TABS = [
  { id: 'branches', label: 'Red de Sedes', shortLabel: 'Sedes', icon: Building2, ariaLabel: 'Gestión de Red de Sedes (Administrador)', adminOnly: true },
  { id: 'users', label: 'Gestión de Usuarios', shortLabel: 'Usuarios', icon: Users, ariaLabel: 'Gestión de Usuarios y Roles (Administrador)', adminOnly: true }
];

const primaryTabs = computed(() =>
  PRIMARY_TABS.filter(tab => canAccess(tab.roles))
);

const overflowTabs = computed(() =>
  OVERFLOW_TABS.filter(tab => (tab.adminOnly ? userRole.value === 'admin' : canAccess(tab.roles)))
);

const activeOverflowTab = computed(() =>
  overflowTabs.value.find(tab => tab.id === props.activeModule) || null
);

const isMoreOpen = ref(false);
const dropdownRef = ref(null);
const triggerRef = ref(null);

const tabButtonClass = (isActive) => [
  'px-3 sm:px-3.5 py-2 min-h-[40px] rounded-xl border text-xs transition-colors flex items-center gap-1.5 shrink-0 whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]',
  isActive
    ? 'bg-[#2D5A3F] text-[#F9F6F0] font-bold shadow-xs border-[#2D5A3F]'
    : 'bg-[#EBE5D8]/70 text-[#4A584E] font-medium border-transparent hover:text-[#1C241E] hover:bg-[#E3DAC9]'
];

const closeMoreMenu = (restoreFocus = false) => {
  if (!isMoreOpen.value) return;
  isMoreOpen.value = false;
  if (restoreFocus) {
    triggerRef.value?.focus();
  }
};

const toggleMoreMenu = () => {
  isMoreOpen.value = !isMoreOpen.value;
};

const selectTab = (moduleId) => {
  isMoreOpen.value = false;
  emit('select-module', moduleId);
};

const handleDocumentPointerDown = (event) => {
  if (dropdownRef.value && !dropdownRef.value.contains(event.target)) {
    isMoreOpen.value = false;
  }
};

const handleFocusOut = (event) => {
  if (isMoreOpen.value && event.relatedTarget && dropdownRef.value && !dropdownRef.value.contains(event.relatedTarget)) {
    isMoreOpen.value = false;
  }
};

watch(isMoreOpen, (open) => {
  if (typeof document === 'undefined') return;
  if (open) {
    document.addEventListener('pointerdown', handleDocumentPointerDown);
  } else {
    document.removeEventListener('pointerdown', handleDocumentPointerDown);
  }
});

watch(() => props.activeModule, () => {
  isMoreOpen.value = false;
});

onBeforeUnmount(() => {
  if (typeof document !== 'undefined') {
    document.removeEventListener('pointerdown', handleDocumentPointerDown);
  }
});
</script>

<style scoped>
/* Fade edges on mobile so horizontally overflowing tabs are discoverable */
@media (max-width: 639.98px) {
  .staff-tabs {
    mask-image: linear-gradient(to right, transparent 0, #000 12px, #000 calc(100% - 24px), transparent 100%);
    padding-inline: 4px 20px;
  }
}
</style>
