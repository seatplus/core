<template>
  <fieldset class="mt-4">
    <legend class="sr-only">
      {{ legend || trans('Options') }}
    </legend>
    <div class="space-y-4 sm:flex sm:items-center sm:space-y-0 sm:space-x-10">
      <ChoiceField
        v-for="option in options"
        :key="option.id"
        v-model="picked"
        type="radio"
        :name="uid"
        :value="option.id"
        :label="option.title"
      />
    </div>
  </fieldset>
</template>

<script setup>
import {ref, useId, watch} from "vue";
import ChoiceField from "@/Shared/Layout/Forms/ChoiceField.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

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
        default: ''
    }
});

const emit = defineEmits(['update:modelValue']);

const picked = ref(props.modelValue)

// Several lists can share a page, so the group name must differ per instance.
const uid = useId()

watch(picked, (newValue) => {
    emit('update:modelValue', newValue)
})
</script>
