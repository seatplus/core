<template>
  <component
    :is="as"
    class="rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line"
    :class="padded ? 'min-w-0 p-4 sm:p-6' : 'overflow-hidden'"
  >
    <slot />
  </component>
</template>

<script setup>
defineProps({
    as: {
        type: String,
        default: 'div',
    },
    padded: {
        type: Boolean,
        default: true,
    },
});
</script>
