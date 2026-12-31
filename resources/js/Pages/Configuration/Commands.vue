<template>
  <div class="flex items-center gap-3">
    <Button
      button-size="small"
      :is-inertia-button="false"
      class="shrink-0"
      @click="clearCache"
    >
      Clear Cache
    </Button>
    <p class="text-sm text-content-muted">
      Full reset: removes all caches, waiting jobs, locks and Horizon data.
    </p>
  </div>
</template>

<script setup>
import { router } from "@inertiajs/vue3";
import Button from "@/Shared/Layout/Button.vue";
import { clear } from "@/actions/Seatplus/Web/Http/Controllers/Configuration/CommandsController";

function clearCache() {
    router.post(clear.url(), {}, { preserveScroll: true });
}
</script>
