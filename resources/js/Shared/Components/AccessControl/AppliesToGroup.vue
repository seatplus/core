<template>
  <div
    v-if="entities.length"
    class="mt-2"
  >
    <p
      class="text-xs font-medium text-content-muted"
      :class="align === 'end' ? 'text-right' : ''"
    >
      {{ label }}
    </p>
    <div
      class="mt-1 flex flex-wrap gap-1.5"
      :class="align === 'end' ? 'justify-end' : ''"
    >
      <EntityChip
        v-for="entity in entities"
        :key="`${entity.entity_type ?? entity.category}-${entity.id}`"
        :entity="entity"
        :variant="variant"
      />
    </div>
  </div>
</template>

<script setup>
import EntityChip from "./EntityChip.vue";

defineProps({
    label: { type: String, required: true },
    // list of { id, entity_type | category, name }
    entities: { type: Array, default: () => [] },
    variant: { type: String, default: "accent" },
    align: { type: String, default: "start" },
});
</script>
