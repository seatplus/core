<template>
  <Card as="section">
    <SectionHeading
      size="medium"
      :description="help"
    >
      {{ title }}
    </SectionHeading>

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
  </Card>
</template>

<script setup>
import Card from "@/Shared/Layout/Cards/Card.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import EntityChip from "./EntityChip.vue";

defineProps({
    title: { type: String, required: true },
    help: { type: String, default: "" },
    // list of { id, entity_type, name }
    entities: { type: Array, default: () => [] },
    empty: { type: String, default: "" },
    emphasizeEmpty: { type: Boolean, default: false },
});
</script>
