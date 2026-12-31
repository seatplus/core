<template>
  <div
    :class="gridClass"
    class="bg-surface-raised grid grid-cols-2 @3xl:gap-1 grid-flow-row hover:bg-surface-muted focus-within:ring-2 focus-within:ring-inset focus-within:ring-focus"
  >
    <slot />
  </div>
</template>

<script setup>
defineProps({
    gridClass: {
        required: true,
        type: String,
    }
});
</script>
