<template>
  <div
    v-if="selectedIds.length"
    class="space-y-2"
  >
    <p class="text-sm font-medium text-content-secondary">
      {{ trans('Selected Entities') }}
    </p>
    <div class="flex flex-wrap gap-x-6 gap-y-2">
      <EntityByIdBlock
        v-for="id in selectedIds"
        :id="id"
        :key="id"
        :image-size="5"
        name-font-size="sm"
        :with-sub-text="false"
      />
    </div>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { usePage } from "@inertiajs/vue3";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import { selectedIdsFromUrl } from "@/composables/useSelectedIds";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const page = usePage();

const selectedIds = computed(() => selectedIdsFromUrl(page.url))
</script>
