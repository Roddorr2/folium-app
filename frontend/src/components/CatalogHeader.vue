<template>
  <header class="sticky top-0 z-40 w-full bg-[#FAF7F0]/95 backdrop-blur-md border-b border-[#E8E1D1] py-2 sm:py-3 shadow-xs font-sans">
    <div class="app-container flex items-center justify-between gap-1.5 sm:gap-4">
      
      <!-- Zona Izquierda: Marca -->
      <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
        <button 
          type="button" 
          @click="$emit('navigate', 'reader')"
          class="flex items-center gap-2 sm:gap-2.5 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F] rounded-xl p-0.5 transition-all"
          aria-label="Ir al Portal de Lectores de Folium"
        >
          <div class="w-8 h-8 sm:w-10 sm:h-10 rounded-xl bg-[#EBE5D8] border border-[#D8CEBC] flex items-center justify-center shadow-xs shrink-0">
            <Feather class="w-4 h-4 sm:w-5 sm:h-5 text-[#2D5A3F] stroke-[1.75]" />
          </div>
          <div class="min-w-0">
            <h1 class="font-serif font-bold text-sm sm:text-xl tracking-tight text-[#152219] leading-none">
              Folium
            </h1>
            <p class="hidden xs:block text-[8px] sm:text-[10px] tracking-[0.12em] sm:tracking-[0.2em] font-semibold text-[#66756A] uppercase mt-0.5 truncate">
              Archivo Bibliotecario
            </p>
          </div>
        </button>
      </div>

      <!-- Zona Central: Toggle de Portales (Lectores / Personal) - Solo para roles de personal -->
      <div v-if="currentUser && canAccessStaff" class="hidden lg:flex items-center justify-center flex-1">
        <nav 
          aria-label="Navegación principal de portales" 
          class="inline-flex items-center justify-center gap-0.5 bg-[#EAE4D7]/80 p-0.5 rounded-lg border border-[#E2DAC8] text-xs font-medium shrink-0"
        >
          <button 
            type="button"
            @click="$emit('navigate', 'reader')"
            :aria-current="activePortal === 'reader' ? 'page' : undefined"
            :class="activePortal === 'reader' ? 'bg-[#F9F6F0] text-[#2D5A3F] font-bold shadow-xs border border-[#E2DAC8]/80' : 'text-[#5A695E] hover:text-[#1C241E]'"
            class="px-3 py-1.5 min-h-[32px] rounded-md transition-all flex items-center gap-1.5 whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
            aria-label="Portal de Lectores"
          >
            <BookOpen class="w-3.5 h-3.5 text-[#2D5A3F]" />
            <span>Lectores</span>
          </button>
          <button 
            type="button"
            @click="$emit('navigate', 'staff')"
            :aria-current="activePortal === 'staff' ? 'page' : undefined"
            :class="activePortal === 'staff' ? 'bg-[#F9F6F0] text-[#2D5A3F] font-bold shadow-xs border border-[#E2DAC8]/80' : 'text-[#5A695E] hover:text-[#1C241E]'"
            class="px-3 py-1.5 min-h-[32px] rounded-md transition-all flex items-center gap-1.5 whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
            aria-label="Portal de Empleados"
          >
            <UserCheck class="w-3.5 h-3.5 text-[#B87333]" />
            <span>Personal</span>
          </button>
        </nav>
      </div>

      <!-- Zona Derecha: Contexto y Sesión -->
      <div class="flex items-center gap-1 sm:gap-3 shrink-0 min-w-0">
        <!-- Selector de Sucursal (Compacto y legible: ciudad corta en móvil, nombre completo en sm+) -->
        <div class="relative flex items-center bg-[#FAF7F0] rounded-lg border border-[#E2DAC8] focus-within:border-[#2D5A3F] focus-within:ring-2 focus-within:ring-[#2D5A3F]/15 px-2 sm:px-2.5 py-1.5 text-xs text-[#1C241E] shadow-xs sm:max-w-[190px] lg:max-w-[220px] min-w-0 transition-all">
          <MapPin class="w-3.5 h-3.5 text-[#2D5A3F] mr-1 sm:mr-1.5 shrink-0 stroke-[1.75]" aria-hidden="true" />
          <!-- Mobile compact display (never truncates mid-word) -->
          <span class="sm:hidden inline-flex items-center gap-0.5 font-semibold text-[11px] text-[#1C241E] whitespace-nowrap pointer-events-none">
            <span>{{ currentBranchShortLabel }}</span>
            <ChevronDown class="w-3 h-3 text-[#66756A] shrink-0" aria-hidden="true" />
          </span>
          <div class="flex flex-col min-w-0">
            <label for="header-branch-select" class="hidden lg:block text-[8px] uppercase tracking-wider text-[#7D8D81] font-semibold leading-tight">Sucursal</label>
            <select 
              id="header-branch-select"
              :value="currentBranchId" 
              @change="$emit('change-branch', Number($event.target.value))"
              aria-label="Sucursal habitual de preferencia"
              class="absolute inset-0 w-full h-full opacity-0 sm:static sm:w-auto sm:h-auto sm:opacity-100 bg-transparent font-semibold text-[#1C241E] focus:outline-none cursor-pointer text-xs truncate sm:max-w-[145px] lg:max-w-[175px] pr-0.5"
            >
              <option v-for="branch in branches" :key="branch.id" :value="branch.id" class="bg-[#F9F6F0] text-[#1C241E]">
                {{ branch.name }}
              </option>
            </select>
          </div>
        </div>

        <!-- Auth Action: Logged In Staff Pill vs Discrete Login Link -->
        <div v-if="currentUser" class="flex items-center gap-1 sm:gap-2 shrink-0 relative">
          <!-- In-App Notifications Bell (RF6.2 / US3-02) -->
          <div class="relative">
            <button
              type="button"
              @click="isNotificationsOpen = !isNotificationsOpen"
              class="relative p-1.5 sm:p-2 rounded-lg sm:rounded-xl bg-[#FAF7F0] hover:bg-[#EBE5D8] text-[#1C241E] border border-[#E2DAC8] transition-colors min-h-[30px] sm:min-h-[34px] min-w-[30px] sm:min-w-[34px] flex items-center justify-center focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
              aria-label="Abrir notificaciones"
              :aria-expanded="isNotificationsOpen"
              title="Notificaciones"
            >
              <Bell class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-[#2D5A3F]" />
              <span
                v-if="unreadNotificationsCount > 0"
                class="absolute -top-1 -right-1 min-w-[16px] h-4 px-1 rounded-full bg-[#8C433E] text-[#F9F6F0] text-[10px] font-bold flex items-center justify-center leading-none"
              >
                {{ unreadNotificationsCount > 9 ? '9+' : unreadNotificationsCount }}
              </span>
            </button>

            <!-- Notifications Dropdown -->
            <div
              v-if="isNotificationsOpen"
              class="absolute right-0 mt-2 w-80 sm:w-96 max-w-[90vw] rounded-2xl bg-[#FAF7F0] border border-[#D8CEBC] shadow-xl z-50 overflow-hidden"
              role="region"
              aria-label="Bandeja de notificaciones"
            >
              <div class="px-4 py-3 border-b border-[#E3DAC9] bg-[#F3EFE6] flex items-center justify-between gap-2">
                <span class="font-serif font-bold text-xs text-[#1C241E]">
                  Notificaciones ({{ unreadNotificationsCount }} sin leer)
                </span>
                <button
                  v-if="unreadNotificationsCount > 0"
                  type="button"
                  @click="$emit('mark-all-notifications-read')"
                  class="text-[11px] font-semibold text-[#2D5A3F] hover:underline"
                >
                  Marcar todas leídas
                </button>
              </div>

              <div v-if="notifications.length === 0" class="p-6 text-center text-xs text-[#6E7B72]">
                No tienes notificaciones registradas todavía.
              </div>

              <ul v-else class="max-h-72 overflow-y-auto divide-y divide-[#E3DAC9]">
                <li
                  v-for="item in notifications"
                  :key="item.id"
                  @click="!item.isRead && $emit('mark-notification-read', item.id)"
                  :class="item.isRead ? 'bg-[#FAF7F0] opacity-80' : 'bg-[#E9F2EB]/60 cursor-pointer hover:bg-[#E9F2EB]'"
                  class="p-3.5 transition-colors space-y-1"
                >
                  <div class="flex items-start justify-between gap-2">
                    <p class="text-xs font-bold text-[#1C241E] leading-snug">{{ item.title }}</p>
                    <span
                      v-if="!item.isRead"
                      class="w-2 h-2 rounded-full bg-[#2D5A3F] shrink-0 mt-1"
                      aria-label="Sin leer"
                    ></span>
                  </div>
                  <p class="text-[11px] text-[#4A584E] leading-relaxed">{{ item.message }}</p>
                </li>
              </ul>
            </div>
          </div>

          <!-- Píldora de Usuario con Tratamiento Editorial Compacto (Visible en tablet/desktop) -->
          <div 
            class="hidden sm:flex items-center gap-1.5 sm:gap-2 px-2.5 sm:px-3 py-1.5 rounded-full bg-[#E9F2EB] border border-[#2D5A3F]/20 text-[#2D5A3F]"
            :title="currentUser.name + ' (' + formattedUserRole + ')'"
          >
            <UserCheck class="w-3.5 h-3.5 sm:w-4 sm:h-4 shrink-0" />
            <span class="text-xs font-semibold hidden xl:inline whitespace-nowrap max-w-[140px] truncate">
              {{ userShortLabel }}
            </span>
          </div>

          <!-- Botón Salir (Con icono y texto, nunca se desborda) -->
          <button 
            type="button"
            @click="$emit('logout')"
            class="px-2 sm:px-3 py-1 sm:py-1.5 rounded-lg sm:rounded-xl bg-[#F5EFEB] hover:bg-[#EBE4D5] text-[#8C433E] text-xs font-bold border border-[#8C433E]/20 transition-all min-h-[30px] sm:min-h-[34px] flex items-center justify-center gap-1 shrink-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#8C433E]"
            aria-label="Cerrar sesión"
            title="Cerrar sesión"
          >
            <LogOut class="w-3.5 h-3.5 shrink-0" />
            <span class="hidden lg:inline">Salir</span>
          </button>
        </div>

        <!-- Login / Reader Sign-Up Link -->
        <button 
          v-else
          type="button"
          @click="$emit('open-login')"
          class="text-[#2D5A3F] hover:text-[#224430] text-xs font-sans font-semibold underline-offset-4 hover:underline transition-colors flex items-center gap-1 min-h-[32px] sm:min-h-[36px] px-1.5 sm:px-2 shrink-0 whitespace-nowrap"
          aria-label="Iniciar sesión o registrarse"
        >
          <span>Iniciar Sesión</span>
        </button>
      </div>

    </div>

    <!-- Mobile Sub-bar: Solo si la pantalla es < md y el usuario tiene rol de personal -->
    <div v-if="currentUser && canAccessStaff" class="app-container flex lg:hidden justify-center pt-2 pb-0.5 border-t border-[#E8E1D1]/60 mt-2">
      <nav 
        aria-label="Navegación móvil de portales" 
        class="inline-flex items-center justify-center gap-0.5 bg-[#EAE4D7]/80 p-0.5 rounded-lg border border-[#E2DAC8] text-xs font-medium w-full max-w-xs"
      >
        <button 
          type="button"
          @click="$emit('navigate', 'reader')"
          :aria-current="activePortal === 'reader' ? 'page' : undefined"
          :class="activePortal === 'reader' ? 'bg-[#F9F6F0] text-[#2D5A3F] font-bold shadow-xs border border-[#E2DAC8]/80' : 'text-[#5A695E] hover:text-[#1C241E]'"
          class="flex-1 justify-center py-1.5 min-h-[34px] rounded-md transition-all flex items-center gap-1.5 text-xs whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
          aria-label="Portal de Lectores"
        >
          <BookOpen class="w-3.5 h-3.5 text-[#2D5A3F]" />
          <span>Lectores</span>
        </button>
        <button 
          type="button"
          @click="$emit('navigate', 'staff')"
          :aria-current="activePortal === 'staff' ? 'page' : undefined"
          :class="activePortal === 'staff' ? 'bg-[#F9F6F0] text-[#2D5A3F] font-bold shadow-xs border border-[#E2DAC8]/80' : 'text-[#5A695E] hover:text-[#1C241E]'"
          class="flex-1 justify-center py-1.5 min-h-[34px] rounded-md transition-all flex items-center gap-1.5 text-xs whitespace-nowrap focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
          aria-label="Portal de Empleados"
        >
          <UserCheck class="w-3.5 h-3.5 text-[#B87333]" />
          <span>Personal</span>
        </button>
      </nav>
    </div>
  </header>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Feather, MapPin, BookOpen, UserCheck, LogOut, Bell, ChevronDown } from 'lucide-vue-next';

const props = defineProps({
  branches: { type: Array, required: true },
  currentBranchId: { type: Number, required: true },
  activePortal: { type: String, default: 'reader' },
  currentUser: { type: Object, default: null },
  canAccessStaff: { type: Boolean, default: false },
  notifications: { type: Array, default: () => [] },
  unreadNotificationsCount: { type: Number, default: 0 }
});

defineEmits([
  'change-branch',
  'navigate',
  'open-login',
  'logout',
  'mark-notification-read',
  'mark-all-notifications-read'
]);

const isNotificationsOpen = ref(false);

const currentBranchShortLabel = computed(() => {
  const active = (props.branches || []).find(b => Number(b.id) === Number(props.currentBranchId));
  if (!active) return 'Sede';
  if (active.city) return active.city;
  const cleaned = String(active.name || '').replace(/^Sede\s+/i, '').trim();
  return cleaned.split(/\s+/)[0] || 'Sede';
});

const userShortLabel = computed(() => {
  if (!props.currentUser) return '';
  return props.currentUser.shortName || props.currentUser.name || '';
});

const formattedUserRole = computed(() => {
  if (!props.currentUser) return '';
  return props.currentUser.role?.displayName || props.currentUser.role?.key || 'Lector';
});
</script>
