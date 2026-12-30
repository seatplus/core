<template>
  <span class="ml-3 shadow-xs rounded-md">
    <button
      type="button"
      :class="[secondary ? 'border-line-strong text-content-secondary bg-surface-raised hover:text-content-muted focus:ring-blue focus:border-blue-300 active:text-content-secondary active:bg-surface-muted' : 'border-transparent text-white bg-accent-solid hover:bg-accent-solid-hover focus:ring-indigo focus:border-indigo-700 active:bg-indigo-700','inline-flex items-center px-4 py-2 border  text-sm leading-5 font-medium rounded-md focus:outline-hidden transition duration-150 ease-in-out']"
    >
      <slot />
    </button>
  </span>
</template>

<script setup>
defineProps({
    secondary: {
        type: Boolean,
        default: false,
    },
});
</script>

<style scoped>

</style>
