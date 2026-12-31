<template>
  <div class="flex items-center gap-3">
    <Button
      button-size="small"
      class="shrink-0"
      @click="clearCache"
    >
      {{ trans('Clear Cache') }}
    </Button>
    <p class="text-sm text-content-muted">
      {{ trans('Full reset: removes all caches, waiting jobs, locks and Horizon data.') }}
    </p>
  </div>
</template>

<script setup>
import { router } from "@inertiajs/vue3";
import Button from "@/Shared/Layout/Button.vue";
import { clear } from "@/actions/Seatplus/Web/Http/Controllers/Configuration/CommandsController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

function clearCache() {
    router.post(clear.url(), {}, { preserveScroll: true });
}
</script>
