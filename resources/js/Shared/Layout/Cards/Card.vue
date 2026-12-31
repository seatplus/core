<template>
  <component
    :is="as"
    class="rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line"
    :class="[padded ? 'min-w-0 p-4 sm:p-6' : { 'overflow-hidden': clip }]"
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
    // Set false when a list of suggestions in an unpadded card has to reach over its edge.
    clip: {
        type: Boolean,
        default: true,
    },
});
</script>
