<template>
  <div
    v-if="selectedIds.length"
    class="space-y-2"
  >
    <p class="text-sm font-medium text-content-secondary">
      Selected Entities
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

const page = usePage();

const selectedIds = computed(() => {
    // Read the character_ids query params off the current URL (replacing Ziggy's
    // route().params); supports both bracketed and plain array notation.
    const query = page.url.split('?')[1] ?? ''
    const params = new URLSearchParams(query)
    const selectedCharacterIds = params.getAll('character_ids[]').concat(params.getAll('character_ids'))

    return _.map(selectedCharacterIds, (id) => parseInt(id))
})
</script>
