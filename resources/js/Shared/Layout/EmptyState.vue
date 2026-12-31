<template>
  <p
    v-if="isPlainText"
    class="px-4 py-6 text-center text-sm text-content-muted in-data-below-heading:text-left sm:px-6"
  >
    {{ title }}
  </p>
  <div
    v-else
    class="px-4 py-12 text-center"
  >
    <component
      :is="icon"
      v-if="icon"
      class="mx-auto mb-2 h-12 w-12 text-content-subtle"
      aria-hidden="true"
    />
    <component
      :is="`h${level}`"
      class="text-sm font-semibold text-content"
    >
      {{ title }}
    </component>
    <p
      v-if="description"
      class="mt-1 text-sm text-content-muted"
    >
      {{ description }}
    </p>
    <div
      v-if="$slots.default"
      class="mt-6"
    >
      <slot />
    </div>
  </div>
</template>

<script setup>
import { computed, useSlots } from 'vue';

const props = defineProps({
    title: {
        type: String,
        required: true,
    },
    description: {
        type: String,
        default: '',
    },
    icon: {
        type: [Object, Function],
        default: null,
    },
    level: {
        type: Number,
        default: 2,
        validator: level => [2, 3, 4].includes(level),
    },
});

const slots = useSlots();

const isPlainText = computed(() => !props.icon && !props.description && !slots.default);
</script>
