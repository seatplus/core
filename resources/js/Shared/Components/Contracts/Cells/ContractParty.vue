<template>
  <div
    data-test="contract-party"
    class="@container space-y-2 text-sm wrap-break-word"
  >
    <EntityByIdBlock
      v-if="id"
      :id="id"
      :key="id"
      :class="blockClass"
      :image-size="10"
      :with-alliance="withAlliance"
      name-font-size="sm"
    />
    <p
      v-else
      class="text-content-muted"
    >
      {{ trans('None') }}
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
        :with-alliance="withAlliance"
        name-font-size="xs"
      />
    </div>
  </div>
</template>

<script setup>
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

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
    },
    withAlliance: {
        required: false,
        type: Boolean,
        default: true
    }
});

// The block cuts the corporation after one line, but a contract names its parties in full.
const blockClass = '*:first:mr-3 @max-[12.5rem]:*:first:hidden [&_p]:whitespace-normal'
</script>
