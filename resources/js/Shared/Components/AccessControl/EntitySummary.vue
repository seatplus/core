<template>
  <section class="rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
    <h2 class="text-base font-semibold text-content">
      {{ title }}
    </h2>
    <p
      v-if="help"
      class="mt-1 text-sm text-content-muted"
    >
      {{ help }}
    </p>

    <div
      v-if="entities.length"
      class="mt-3 flex flex-wrap gap-2"
    >
      <EntityChip
        v-for="entity in entities"
        :key="`${entity.entity_type}-${entity.id}`"
        :entity="entity"
      />
    </div>
    <p
      v-else
      class="mt-3 text-sm"
      :class="emphasizeEmpty ? 'font-medium text-content' : 'text-content-muted'"
    >
      {{ empty }}
    </p>
  </section>
</template>

<script setup>
import EntityChip from "./EntityChip.vue";

defineProps({
    title: { type: String, required: true },
    help: { type: String, default: null },
    // list of { id, entity_type, name }
    entities: { type: Array, default: () => [] },
    empty: { type: String, default: "" },
    emphasizeEmpty: { type: Boolean, default: false },
});
</script>
