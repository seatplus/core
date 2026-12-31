<template>
  <label
    class="flex items-start gap-3 text-sm text-content"
    :class="$attrs.class"
    :style="$attrs.style"
  >
    <input
      v-model="model"
      v-bind="omit($attrs, ['class', 'style'])"
      :type="type"
      :value="value"
      class="mt-0.5 h-4 w-4 shrink-0 border-content-muted bg-surface-raised text-accent-solid checked:border-transparent checked:bg-accent-solid focus:ring-focus focus:ring-offset-surface-raised disabled:opacity-50"
      :class="{ rounded: type === 'checkbox' }"
    >
    <span class="min-w-0 wrap-break-word">
      <slot>{{ label }}</slot>
    </span>
  </label>
</template>

<script setup>
import { omit } from 'lodash';

defineOptions({ inheritAttrs: false });

defineProps({
    type: {
        type: String,
        required: true,
        validator: type => ['checkbox', 'radio'].includes(type),
    },
    value: {
        type: [String, Number, Boolean],
        default: undefined,
    },
    label: {
        type: String,
        default: '',
    },
});

const model = defineModel({ type: [String, Number, Boolean, Array], default: undefined });
</script>
