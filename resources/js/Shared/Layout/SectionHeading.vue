<template>
  <div
    :class="[$attrs.class, { 'flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2': $slots.actions }]"
    :style="$attrs.style"
  >
    <div class="min-w-0">
      <component
        :is="`h${level}`"
        v-bind="omit($attrs, ['class', 'style'])"
        class="wrap-break-word"
        :class="sizeClasses[size]"
      >
        <slot />
      </component>
      <p
        v-if="$slots.description || description"
        class="mt-1 max-w-4xl text-sm text-content-muted"
      >
        <slot name="description">
          {{ description }}
        </slot>
      </p>
    </div>
    <slot name="actions" />
  </div>
</template>

<script setup>
import { omit } from 'lodash';

defineOptions({ inheritAttrs: false });

defineProps({
    level: {
        type: Number,
        default: 2,
        validator: level => [2, 3, 4].includes(level),
    },
    size: {
        type: String,
        default: 'large',
        validator: size => ['small', 'medium', 'large'].includes(size),
    },
    description: {
        type: String,
        default: '',
    },
});

const sizeClasses = {
    small: 'text-xs font-medium uppercase tracking-wide text-content-muted',
    medium: 'text-base font-semibold text-content',
    large: 'text-lg leading-6 font-medium text-content',
};
</script>
