<template>
  <Teleport to="body">
    <div 
      v-if="isOpen" 
      ref="modalRef"
      class="fixed inset-0 z-50 flex items-end md:items-center justify-center p-0 sm:p-4 md:p-6 overflow-hidden bg-[#141A16]/70 backdrop-blur-md transition-all motion-reduce:transition-none"
      role="dialog"
      aria-modal="true"
      aria-labelledby="login-modal-title"
      tabindex="-1"
    >
      <div class="paper-card w-full max-w-md rounded-t-3xl md:rounded-2xl rounded-b-none md:rounded-b-2xl p-6 sm:p-8 border-t md:border border-[#E3DAC9] shadow-2xl relative space-y-5 animate-in slide-in-from-bottom-full md:slide-in-from-bottom-0 md:zoom-in-95 duration-300 ease-out max-h-[92dvh] md:max-h-[88vh] flex flex-col overflow-y-auto">
        <!-- Drag Handle for Mobile Bottom Sheet -->
        <div class="w-12 h-1.5 bg-[#C5BBAA] rounded-full mx-auto mb-1 md:hidden shrink-0"></div>
        
        <!-- Modal Header -->
        <div class="flex items-start justify-between border-b border-[#E3DAC9]/80 pb-4">
          <div class="flex items-center gap-3.5">
            <div class="w-11 h-11 rounded-2xl bg-[#2D5A3F] text-[#F9F6F0] flex items-center justify-center font-bold text-lg border border-[#224430] shrink-0 shadow-sm">
              <UserPlus v-if="activeTab === 'register'" class="w-5 h-5" />
              <Lock v-else class="w-5 h-5" />
            </div>
            <div>
              <h3 id="login-modal-title" class="text-xl font-bold font-serif text-[#1C241E] tracking-tight">
                {{ activeTab === 'register' ? 'Crear Cuenta de Lector' : 'Iniciar Sesión' }}
              </h3>
              <p class="text-xs text-[#4A584E] font-sans mt-0.5">
                {{ activeTab === 'register'
                  ? 'Regístrate para solicitar préstamos, reservas y traslados.'
                  : 'Ingresa con tu cuenta de lector o de personal.' }}
              </p>
            </div>
          </div>
          <button 
            type="button"
            @click="$emit('close')" 
            class="text-[#7D8D81] hover:text-[#1C241E] hover:bg-[#EBE5D8]/50 p-2 min-w-[44px] min-h-[44px] flex items-center justify-center rounded-xl transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
            aria-label="Cerrar modal de autenticación"
          >
            <X class="w-5 h-5" />
          </button>
        </div>

        <!-- Tab Switcher -->
        <div
          role="tablist"
          aria-label="Opciones de acceso"
          class="grid grid-cols-2 gap-1 bg-[#EAE4D7]/80 p-1 rounded-xl border border-[#E2DAC8] font-sans text-xs"
        >
          <button
            type="button"
            role="tab"
            :aria-selected="activeTab === 'login'"
            @click="switchTab('login')"
            :class="activeTab === 'login'
              ? 'bg-[#F9F6F0] text-[#2D5A3F] font-bold shadow-xs border border-[#E2DAC8]/80'
              : 'text-[#5A695E] hover:text-[#1C241E] font-medium'"
            class="py-2 px-3 rounded-lg transition-all focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
          >
            Iniciar Sesión
          </button>
          <button
            type="button"
            role="tab"
            :aria-selected="activeTab === 'register'"
            @click="switchTab('register')"
            :class="activeTab === 'register'
              ? 'bg-[#F9F6F0] text-[#2D5A3F] font-bold shadow-xs border border-[#E2DAC8]/80'
              : 'text-[#5A695E] hover:text-[#1C241E] font-medium'"
            class="py-2 px-3 rounded-lg transition-all focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]"
          >
            Crear Cuenta
          </button>
        </div>

        <!-- Contextual prompt when redirected from loan/reserve/ILL action -->
        <div
          v-if="contextMessage"
          role="status"
          class="p-3 rounded-xl bg-[#E9F2EB] border border-[#2D5A3F]/25 text-xs text-[#1E402C] font-medium font-sans leading-relaxed"
        >
          {{ contextMessage }}
        </div>

        <!-- Form Error Alert -->
        <div v-if="errorMessage" role="alert" class="p-3.5 rounded-xl bg-[#F9EDED] border border-[#8C433E]/30 text-xs text-[#8C433E] font-medium animate-in fade-in duration-150">
          {{ errorMessage }}
        </div>

        <!-- LOGIN FORM -->
        <form v-if="activeTab === 'login'" novalidate @submit.prevent="handleLoginSubmit" class="space-y-4 font-sans">
          <div class="space-y-1.5">
            <label for="login-email" class="block text-xs font-semibold text-[#1C241E]">Correo electrónico *</label>
            <input 
              id="login-email"
              v-model="email" 
              @blur="touchField('email')"
              @input="touchField('email')"
              type="email" 
              aria-required="true"
              :aria-invalid="!!(loginErrors.email && touched.email)"
              :aria-describedby="loginErrors.email && touched.email ? 'login-email-error' : undefined"
              aria-label="Correo electrónico de usuario"
              placeholder="ej. lector@correo.com" 
              :class="inputClass(!!(loginErrors.email && touched.email))"
            />
            <span v-if="loginErrors.email && touched.email" id="login-email-error" role="alert" class="text-[#8C433E] text-[11px] font-medium block animate-in fade-in duration-150">
              {{ loginErrors.email }}
            </span>
          </div>

          <div class="space-y-1.5">
            <label for="login-password" class="block text-xs font-semibold text-[#1C241E]">Contraseña *</label>
            <input 
              id="login-password"
              v-model="password" 
              @blur="touchField('password')"
              @input="touchField('password')"
              type="password" 
              aria-required="true"
              :aria-invalid="!!(loginErrors.password && touched.password)"
              :aria-describedby="loginErrors.password && touched.password ? 'login-password-error' : undefined"
              aria-label="Contraseña de usuario"
              placeholder="••••••••" 
              :class="inputClass(!!(loginErrors.password && touched.password))"
            />
            <span v-if="loginErrors.password && touched.password" id="login-password-error" role="alert" class="text-[#8C433E] text-[11px] font-medium block animate-in fade-in duration-150">
              {{ loginErrors.password }}
            </span>
          </div>

          <button 
            type="submit" 
            :disabled="isSubmitting || !isLoginValid"
            aria-label="Iniciar sesión"
            class="w-full py-3.5 min-h-[48px] bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] font-bold text-sm rounded-xl shadow-md transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F] active:scale-[0.99] mt-2"
          >
            <span v-if="isSubmitting" class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
            <span>Iniciar Sesión</span>
          </button>

          <p class="text-center text-xs text-[#4A584E] pt-1">
            ¿Primera vez en Folium?
            <button
              type="button"
              @click="switchTab('register')"
              class="font-semibold text-[#2D5A3F] hover:underline ml-1"
            >
              Crea tu cuenta de lector
            </button>
          </p>
        </form>

        <!-- REGISTER FORM (READER ONLY) -->
        <form v-else novalidate @submit.prevent="handleRegisterSubmit" class="space-y-3.5 font-sans">
          <div class="space-y-1.5">
            <label for="register-name" class="block text-xs font-semibold text-[#1C241E]">Nombre completo *</label>
            <input 
              id="register-name"
              v-model="regName" 
              @blur="touchField('regName')"
              @input="touchField('regName')"
              type="text" 
              aria-required="true"
              :aria-invalid="!!(registerErrors.name && touched.regName)"
              placeholder="ej. Ana Torres" 
              :class="inputClass(!!(registerErrors.name && touched.regName))"
            />
            <span v-if="registerErrors.name && touched.regName" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
              {{ registerErrors.name }}
            </span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="space-y-1.5">
              <label for="register-dni" class="block text-xs font-semibold text-[#1C241E]">DNI *</label>
              <input 
                id="register-dni"
                v-model="regDni" 
                @blur="touchField('regDni')"
                @input="touchField('regDni')"
                type="text" 
                maxlength="20"
                aria-required="true"
                :aria-invalid="!!(registerErrors.dni && touched.regDni)"
                placeholder="ej. 45678912" 
                :class="inputClass(!!(registerErrors.dni && touched.regDni))"
              />
              <span v-if="registerErrors.dni && touched.regDni" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
                {{ registerErrors.dni }}
              </span>
            </div>

            <div class="space-y-1.5">
              <label for="register-branch" class="block text-xs font-semibold text-[#1C241E]">Sucursal preferida *</label>
              <select
                id="register-branch"
                v-model="regBranchId"
                @blur="touchField('regBranchId')"
                @change="touchField('regBranchId')"
                aria-required="true"
                :aria-invalid="!!(registerErrors.branch_id && touched.regBranchId)"
                :class="inputClass(!!(registerErrors.branch_id && touched.regBranchId))"
              >
                <option value="" disabled>Selecciona una sede</option>
                <option v-for="branch in branches" :key="branch.id" :value="Number(branch.id)">
                  {{ branch.name }}
                </option>
              </select>
              <span v-if="registerErrors.branch_id && touched.regBranchId" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
                {{ registerErrors.branch_id }}
              </span>
            </div>
          </div>

          <div class="space-y-1.5">
            <label for="register-email" class="block text-xs font-semibold text-[#1C241E]">Correo electrónico *</label>
            <input 
              id="register-email"
              v-model="regEmail" 
              @blur="touchField('regEmail')"
              @input="touchField('regEmail')"
              type="email" 
              aria-required="true"
              :aria-invalid="!!(registerErrors.email && touched.regEmail)"
              placeholder="ej. ana@correo.com" 
              :class="inputClass(!!(registerErrors.email && touched.regEmail))"
            />
            <span v-if="registerErrors.email && touched.regEmail" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
              {{ registerErrors.email }}
            </span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="space-y-1.5">
              <label for="register-password" class="block text-xs font-semibold text-[#1C241E]">Contraseña *</label>
              <input 
                id="register-password"
                v-model="regPassword" 
                @blur="touchField('regPassword')"
                @input="touchField('regPassword')"
                type="password" 
                aria-required="true"
                :aria-invalid="!!(registerErrors.password && touched.regPassword)"
                placeholder="Mín. 6 caracteres" 
                :class="inputClass(!!(registerErrors.password && touched.regPassword))"
              />
              <span v-if="registerErrors.password && touched.regPassword" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
                {{ registerErrors.password }}
              </span>
            </div>

            <div class="space-y-1.5">
              <label for="register-password-confirm" class="block text-xs font-semibold text-[#1C241E]">Confirmar *</label>
              <input 
                id="register-password-confirm"
                v-model="regPasswordConfirm" 
                @blur="touchField('regPasswordConfirm')"
                @input="touchField('regPasswordConfirm')"
                type="password" 
                aria-required="true"
                :aria-invalid="!!(registerErrors.password_confirmation && touched.regPasswordConfirm)"
                placeholder="Repetir contraseña" 
                :class="inputClass(!!(registerErrors.password_confirmation && touched.regPasswordConfirm))"
              />
              <span v-if="registerErrors.password_confirmation && touched.regPasswordConfirm" role="alert" class="text-[#8C433E] text-[11px] font-medium block">
                {{ registerErrors.password_confirmation }}
              </span>
            </div>
          </div>

          <p class="text-[11px] text-[#5A695E]">
            Tu cuenta se creará con rol de <strong class="text-[#1C241E]">Lector Registrado</strong>.
          </p>

          <button 
            type="submit" 
            :disabled="isSubmitting || !isRegisterValid"
            aria-label="Crear cuenta de lector"
            class="w-full py-3.5 min-h-[48px] bg-[#2D5A3F] hover:bg-[#224430] text-[#F9F6F0] font-bold text-sm rounded-xl shadow-md transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F] active:scale-[0.99]"
          >
            <span v-if="isSubmitting" class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
            <span>Crear Cuenta de Lector</span>
          </button>

          <p class="text-center text-xs text-[#4A584E] pt-1">
            ¿Ya tienes una cuenta?
            <button
              type="button"
              @click="switchTab('login')"
              class="font-semibold text-[#2D5A3F] hover:underline ml-1"
            >
              Inicia sesión
            </button>
          </p>
        </form>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import { Lock, UserPlus, X } from 'lucide-vue-next';
import { apiService } from '../services/api';
import { useFocusTrap } from '../composables/useFocusTrap';

const props = defineProps({
  isOpen: { type: Boolean, default: false },
  initialTab: { type: String, default: 'login' },
  contextMessage: { type: String, default: '' },
  branches: { type: Array, default: () => [] },
  defaultBranchId: { type: Number, default: null }
});

const emit = defineEmits(['close', 'login-success']);

const modalRef = ref(null);
useFocusTrap(modalRef, computed(() => props.isOpen), () => emit('close'));

const activeTab = ref(props.initialTab === 'register' ? 'register' : 'login');

const email = ref('');
const password = ref('');

const regName = ref('');
const regDni = ref('');
const regBranchId = ref('');
const regEmail = ref('');
const regPassword = ref('');
const regPasswordConfirm = ref('');

const isSubmitting = ref(false);
const errorMessage = ref('');

const touched = reactive({
  email: false,
  password: false,
  regName: false,
  regDni: false,
  regBranchId: false,
  regEmail: false,
  regPassword: false,
  regPasswordConfirm: false
});

const syncDefaultBranch = () => {
  if (props.defaultBranchId && props.branches.some(b => Number(b.id) === Number(props.defaultBranchId))) {
    regBranchId.value = Number(props.defaultBranchId);
  } else if (props.branches.length > 0 && !regBranchId.value) {
    regBranchId.value = Number(props.branches[0].id);
  }
};

watch(() => props.isOpen, (open) => {
  if (open) {
    activeTab.value = props.initialTab === 'register' ? 'register' : 'login';
    errorMessage.value = '';
    syncDefaultBranch();
  }
});

watch(() => props.initialTab, (tab) => {
  if (props.isOpen) {
    activeTab.value = tab === 'register' ? 'register' : 'login';
  }
});

watch(() => props.branches, () => {
  if (props.isOpen && !regBranchId.value) {
    syncDefaultBranch();
  }
});

const switchTab = (tab) => {
  activeTab.value = tab;
  errorMessage.value = '';
};

const touchField = (field) => {
  touched[field] = true;
};

const inputClass = (hasError) => [
  'w-full px-4 py-2.5 rounded-xl bg-[#FBF9F4] border text-[#1C241E] text-base md:text-sm transition-all focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2D5A3F]',
  hasError
    ? 'border-[#8C433E] focus:ring-2 focus:ring-[#8C433E]/20'
    : 'border-[#E2DCCF] focus:ring-2 focus:ring-[#2D5A3F]/20 focus:border-[#2D5A3F]'
];

const isValidEmail = (value) => {
  const atIndex = value.indexOf('@');
  if (atIndex <= 0 || value.indexOf('@', atIndex + 1) !== -1 || /\s/.test(value)) {
    return false;
  }
  const domain = value.slice(atIndex + 1);
  const dotIndex = domain.indexOf('.');
  return dotIndex > 0 && dotIndex < domain.length - 1;
};

const loginErrors = computed(() => {
  const errs = {};
  if (!email.value || email.value.trim() === '') {
    errs.email = 'El correo electrónico es obligatorio.';
  } else if (!isValidEmail(email.value.trim())) {
    errs.email = 'Ingresa un formato de correo electrónico válido.';
  }

  if (!password.value) {
    errs.password = 'La contraseña es obligatoria.';
  }

  return errs;
});

const isLoginValid = computed(() => Object.keys(loginErrors.value).length === 0);

const registerErrors = computed(() => {
  const errs = {};
  if (!regName.value || regName.value.trim() === '') {
    errs.name = 'El nombre completo es obligatorio.';
  }
  if (!regDni.value || regDni.value.trim() === '') {
    errs.dni = 'El DNI es obligatorio.';
  }
  if (!regBranchId.value) {
    errs.branch_id = 'Selecciona tu sucursal.';
  }
  if (!regEmail.value || regEmail.value.trim() === '') {
    errs.email = 'El correo electrónico es obligatorio.';
  } else if (!isValidEmail(regEmail.value.trim())) {
    errs.email = 'Ingresa un formato de correo electrónico válido.';
  }
  if (!regPassword.value) {
    errs.password = 'La contraseña es obligatoria.';
  } else if (regPassword.value.length < 6) {
    errs.password = 'Mínimo 6 caracteres.';
  }
  if (!regPasswordConfirm.value) {
    errs.password_confirmation = 'Confirma tu contraseña.';
  } else if (regPasswordConfirm.value !== regPassword.value) {
    errs.password_confirmation = 'Las contraseñas no coinciden.';
  }
  return errs;
});

const isRegisterValid = computed(() => Object.keys(registerErrors.value).length === 0);

const handleLoginSubmit = async () => {
  touched.email = true;
  touched.password = true;

  if (!isLoginValid.value) return;

  isSubmitting.value = true;
  errorMessage.value = '';

  try {
    const data = await apiService.login({
      email: email.value.trim(),
      password: password.value
    });

    password.value = '';
    emit('login-success', data);
    emit('close');
  } catch (err) {
    errorMessage.value = err?.data?.message || 'Credenciales no válidas. Verifica el usuario e intenta de nuevo.';
  } finally {
    isSubmitting.value = false;
  }
};

const handleRegisterSubmit = async () => {
  touched.regName = true;
  touched.regDni = true;
  touched.regBranchId = true;
  touched.regEmail = true;
  touched.regPassword = true;
  touched.regPasswordConfirm = true;

  if (!isRegisterValid.value) return;

  isSubmitting.value = true;
  errorMessage.value = '';

  try {
    const data = await apiService.register({
      name: regName.value.trim(),
      dni: regDni.value.trim(),
      branch_id: Number(regBranchId.value),
      email: regEmail.value.trim(),
      password: regPassword.value,
      password_confirmation: regPasswordConfirm.value
    });

    regPassword.value = '';
    regPasswordConfirm.value = '';
    emit('login-success', data);
    emit('close');
  } catch (err) {
    const firstFieldError = err?.data?.errors
      ? Object.values(err.data.errors).flat()[0]
      : null;
    errorMessage.value = firstFieldError || err?.data?.message || 'No fue posible crear la cuenta. Revisa los datos e intenta de nuevo.';
  } finally {
    isSubmitting.value = false;
  }
};
</script>
