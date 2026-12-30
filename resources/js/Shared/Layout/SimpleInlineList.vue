<template>
  <fieldset class="mt-4">
    <legend class="sr-only">
      {{ legend }}
    </legend>
    <div class="space-y-4 sm:flex sm:items-center sm:space-y-0 sm:space-x-10">
      <div
        v-for="option in options"
        :key="option.id"
        class="flex items-center"
      >
        <input
          :id="`${uid}-${option.id}`"
          v-model="picked"
          :name="uid"
          :value="option.id"
          type="radio"
          class="h-4 w-4 border-line-strong bg-surface-raised text-accent-solid checked:border-transparent checked:bg-accent-solid focus:ring-focus focus:ring-offset-surface-raised"
        >
        <label
          :for="`${uid}-${option.id}`"
          class="ml-3 block text-sm font-medium text-content-secondary"
        >
          {{ option.title }}
        </label>
      </div>
    </div>
  </fieldset>
</template>

<script setup>
import {ref, useId, watch} from "vue";

const props = defineProps({
    modelValue: {
        type: String,
        default: ''
    },
    options: {
        required: false,
        type: Array,
        default: () => []
    },
    legend: {
        required: false,
        type: String,
        default: 'Options'
    }
});

const emit = defineEmits(['update:modelValue']);

const picked = ref(props.modelValue)

// Several lists can share a page, so the ids and the group name must differ per instance.
const uid = useId()

watch(picked, (newValue) => {
    emit('update:modelValue', newValue)
})
</script>
