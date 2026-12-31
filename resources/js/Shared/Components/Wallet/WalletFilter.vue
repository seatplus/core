<template>
  <Card>
    <ComboboxField
      id="wallet-ref-type-filter"
      v-model:query="query"
      label="Filter journal entries"
      name="wallet-ref-type-filter"
      placeholder="Search entry types…"
      button-label="Show entry types"
      empty-text="No matching entry types"
      :options="options"
      :disabled="disabled"
      @update:model-value="add"
    />

    <div
      v-if="modelValue.length"
      class="mt-2 flex flex-wrap gap-1"
    >
      <DismissibleButton
        v-for="name in modelValue"
        :id="name"
        :key="name"
        :name="label(name)"
        @remove="remove"
      />
    </div>
  </Card>
</template>

<script setup>
import { computed, ref } from "vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import ComboboxField from "@/Shared/Layout/Forms/ComboboxField.vue";
import DismissibleButton from "@/Shared/Layout/Buttons/DismissibleButton.vue";

const props = defineProps({
    // Selected ref_type strings (v-model).
    modelValue: {
        required: true,
        type: Array
    },
    refTypes: {
        required: false,
        type: Array,
        default: () => []
    },
    disabled: {
        required: false,
        type: Boolean,
        default: false
    }
});

const emit = defineEmits(['update:modelValue']);

const query = ref('')

const label = (refType) => refType.replaceAll('_', ' ')

const options = computed(() => {
    const needle = label(query.value.trim().toLowerCase())

    return props.refTypes
        .filter((type) => ! props.modelValue.includes(type))
        .filter((type) => label(type.toLowerCase()).includes(needle))
        .map((type) => ({ id: type, name: label(type) }))
})

function add(option) {
    emit('update:modelValue', [...props.modelValue, option.id])
    query.value = ''
}

function remove(name) {
    emit('update:modelValue', props.modelValue.filter((type) => type !== name))
}
</script>
