<template>
  <div
    data-test="contract-party"
    class="space-y-2 text-sm wrap-anywhere"
  >
    <EntityByIdBlock
      v-if="id"
      :id="id"
      :key="id"
      :class="blockClass"
      :image-size="10"
      name-font-size="sm"
    />
    <p
      v-else
      class="text-content-muted"
    >
      None
    </p>

    <div v-if="secondaryId">
      <p class="text-xs text-content-muted">
        {{ secondaryLabel }}
      </p>
      <EntityByIdBlock
        :id="secondaryId"
        :key="secondaryId"
        :class="blockClass"
        :image-size="6"
        name-font-size="xs"
      />
    </div>
  </div>
</template>

<script setup>
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";

defineProps({
    id: {
        required: false,
        type: Number,
        default: 0
    },
    secondaryId: {
        required: false,
        type: Number,
        default: 0
    },
    secondaryLabel: {
        required: false,
        type: String,
        default: ''
    }
});

// The block cuts the corporation, a contract needs both names in full.
const blockClass = '*:first:mr-3 sm:max-lg:*:first:hidden [&_p]:whitespace-normal'
</script>
