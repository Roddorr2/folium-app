<template>
  <div
    :class="[
      'relative overflow-hidden rounded-lg border shadow-paper-sm select-none shrink-0 aspect-[2/3]',
      sizeClasses,
      palette.surface,
      palette.border
    ]"
    :role="showImage ? undefined : 'img'"
    :aria-label="showImage ? undefined : `Portada tipográfica de ${title}`"
  >
    <!-- Deterministic typographic cloth-bound fallback (always rendered underneath to prevent CLS) -->
    <div
      :aria-hidden="showImage ? 'true' : undefined"
      class="absolute inset-0 flex flex-col justify-between p-2.5 pl-3.5 text-[#F9F6F0]"
    >
      <!-- Book spine crease -->
      <div
        class="pointer-events-none absolute inset-y-0 left-0 w-2 bg-black/20 border-r border-white/15"
        aria-hidden="true"
      ></div>

      <!-- Fine editorial inner frame -->
      <div
        class="pointer-events-none absolute inset-1.5 left-2.5 rounded-[2px] border border-[#F9F6F0]/25"
        aria-hidden="true"
      ></div>

      <div class="relative z-10 pt-0.5">
        <p
          :class="[
            'font-serif font-bold leading-tight tracking-tight text-[#F9F6F0] break-words',
            size === 'sm' ? 'text-[11px] line-clamp-4' : 'text-xs sm:text-sm line-clamp-4'
          ]"
        >
          {{ title }}
        </p>
      </div>

      <div class="relative z-10 space-y-1">
        <div class="w-5 h-px bg-[#F9F6F0]/45" aria-hidden="true"></div>
        <p
          v-if="author"
          :class="[
            'font-sans font-medium text-[#F9F6F0]/85 leading-snug break-words',
            size === 'sm' ? 'text-[9px] line-clamp-2' : 'text-[10px] line-clamp-2'
          ]"
        >
          {{ author }}
        </p>
      </div>
    </div>

    <!-- External Open Library cover image -->
    <img
      v-if="coverUrl && !hasImageError"
      :src="coverUrl"
      :alt="`Portada de ${title}`"
      loading="lazy"
      decoding="async"
      referrerpolicy="no-referrer"
      @load="handleImageLoad"
      @error="hasImageError = true"
      :class="[
        'relative z-20 w-full h-full object-cover transition-opacity duration-200 motion-reduce:transition-none',
        isImageLoaded ? 'opacity-100' : 'opacity-0'
      ]"
    />
  </div>
</template>

<script setup lang="ts">
import { ref, computed, watch } from 'vue';

const props = withDefaults(defineProps<{
  title: string;
  author?: string;
  isbn?: string | null;
  size?: 'sm' | 'md' | 'lg';
}>(), {
  author: '',
  isbn: null,
  size: 'md'
});

const hasImageError = ref(false);
const isImageLoaded = ref(false);

const cleanIsbn = computed(() => {
  if (!props.isbn) return '';
  const digits = String(props.isbn).replace(/[^0-9Xx]/g, '');
  return digits.length >= 10 ? digits : '';
});

const coverUrl = computed(() => {
  if (!cleanIsbn.value) return '';
  return `https://covers.openlibrary.org/b/isbn/${encodeURIComponent(cleanIsbn.value)}-M.jpg?default=false`;
});

const showImage = computed(() => Boolean(coverUrl.value && !hasImageError.value && isImageLoaded.value));

watch(cleanIsbn, () => {
  hasImageError.value = false;
  isImageLoaded.value = false;
});

const handleImageLoad = (event: Event) => {
  const img = event.target as HTMLImageElement | null;
  // Open Library may occasionally return a 1x1 transparent pixel instead of 404
  if (!img || img.naturalWidth <= 1 || img.naturalHeight <= 1) {
    hasImageError.value = true;
    isImageLoaded.value = false;
    return;
  }
  isImageLoaded.value = true;
};

const hashTitle = (text: string): number => {
  let hash = 5381;
  for (let i = 0; i < text.length; i++) {
    hash = Math.trunc((hash << 5) + hash + text.charCodeAt(i));
  }
  return Math.abs(hash);
};

const PALETTES = [
  { surface: 'bg-[#2D5A3F]', border: 'border-[#1F402C]' }, // Deep forest green
  { surface: 'bg-[#7B3632]', border: 'border-[#5A2421]' }  // Deep archival garnet
] as const;

const palette = computed(() => PALETTES[hashTitle(props.title || '') % PALETTES.length]);

const sizeClasses = computed(() => {
  if (props.size === 'sm') return 'w-20';
  if (props.size === 'lg') return 'w-24 sm:w-28';
  return 'w-24';
});
</script>
