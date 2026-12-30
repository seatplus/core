<template>
  <li
    class="relative"
    @click="toggle"
  >
    <button
      type="button"
      class="flex w-full cursor-pointer items-center justify-between gap-2 px-6 py-5 text-left hover:bg-surface-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus"
      :aria-pressed="isSelected"
    >
      <EntityBlock
        :entity="entity"
        class="min-w-0 flex-1"
      />
      <CheckCircleIcon
        v-if="isSelected"
        class="h-8 w-8 shrink-0 text-success-icon"
        aria-hidden="true"
      />
    </button>
  </li>
</template>

<script setup>
import { computed } from "vue";
import { CheckCircleIcon } from "@heroicons/vue/24/outline";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";

const props = defineProps({
    entity: {
        type: Object,
        required: true
    },
    modelValue: {
        type: Array,
        default: () => []
    }
});

const emit = defineEmits(['update:modelValue']);

const isSelected = computed(() => props.modelValue.includes(props.entity.id))

function toggle() {
    emit('update:modelValue', isSelected.value
        ? props.modelValue.filter((id) => id !== props.entity.id)
        : [...props.modelValue, props.entity.id])
}
</script>
