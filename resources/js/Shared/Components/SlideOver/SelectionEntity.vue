<template>
  <ListRow
    button
    class="px-6 py-5"
    :aria-pressed="isSelected"
    @click="toggle"
  >
    <EntityBlock :entity="entity" />
    <template #trailing>
      <CheckCircleIcon
        v-if="isSelected"
        class="h-8 w-8 shrink-0 text-success-icon"
        aria-hidden="true"
      />
    </template>
  </ListRow>
</template>

<script setup>
import ListRow from "@/Shared/Layout/ListRow.vue";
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
