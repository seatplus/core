<template>
  <Deferred :data="data">
    <template #fallback>
      <div
        class="space-y-3 p-4"
        role="status"
      >
        <span class="sr-only">Loading…</span>
        <div
          v-for="n in 5"
          :key="n"
          class="h-4 w-full rounded bg-surface-strong animate-pulse"
        />
      </div>
    </template>

    <template #rescue="{ reloading }">
      <div class="p-4 text-center text-sm text-content-muted">
        <p>This could not be loaded.</p>
        <button
          type="button"
          class="mt-2 font-medium text-accent hover:text-accent-hover rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:opacity-50"
          :disabled="reloading"
          @click="retry"
        >
          Try again
        </button>
      </div>
    </template>

    <slot />
  </Deferred>
</template>

<script setup>
import { Deferred, router } from "@inertiajs/vue3";

const props = defineProps({
    data: {
        required: true,
        type: [String, Array]
    }
});

const retry = () => {
    const keys = [props.data].flat();

    router.reload({ only: keys, reset: keys });
};
</script>
