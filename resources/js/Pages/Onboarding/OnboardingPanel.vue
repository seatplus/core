<template>
  <div class="overflow-hidden rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line lg:grid lg:grid-cols-3">
    <div class="bg-accent-solid px-6 py-8 text-solid-content sm:px-10 lg:py-10">
      <h1 class="text-2xl font-bold tracking-tight">
        {{ title }}
      </h1>
      <div class="mt-4 max-w-prose space-y-4 text-base">
        <slot name="description" />
      </div>
    </div>

    <div class="flex flex-col justify-between gap-8 px-6 py-8 sm:px-10 lg:col-span-2 lg:min-h-96 lg:py-10">
      <slot />
      <div class="sm:flex sm:justify-end">
        <slot name="footer" />
      </div>
    </div>
  </div>
</template>

<script setup>
defineProps({
    title: {
        type: String,
        required: true,
    },
});
</script>
