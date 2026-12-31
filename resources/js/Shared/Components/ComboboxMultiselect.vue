<template>
  <div>
    <ComboboxField
      :id="inputId"
      v-model="selected"
      v-model:query="query"
      multiple
      floating
      :label="label"
      :placeholder="placeholder ?? trans('Search…')"
      :options="filteredOptions"
      :empty-text="options.length ? trans('No match') : (emptyLabel ?? trans('None available'))"
      @closed="query = ''"
    />

    <div
      v-if="selected.length"
      class="mt-2 flex flex-wrap gap-1"
    >
      <DismissibleButton
        v-for="option in selected"
        :id="option.id"
        :key="option.id"
        :name="option.name"
        @remove="remove"
      />
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import ComboboxField from "@/Shared/Layout/Forms/ComboboxField.vue";
import DismissibleButton from "@/Shared/Layout/Buttons/DismissibleButton.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    modelValue: {
        type: Array,
        default: () => [],
    },
    // list of { id, name }
    options: {
        type: Array,
        default: () => [],
    },
    label: {
        type: String,
        required: true,
    },
    // Optional id on the text input — a stable hook for the region/system filter in browser tests.
    inputId: {
        type: String,
        default: undefined,
    },
    placeholder: {
        type: String,
        default: undefined,
    },
    emptyLabel: {
        type: String,
        default: undefined,
    },
});

const emit = defineEmits(["update:modelValue"]);

const query = ref("");

const selected = computed({
    get: () => props.modelValue,
    set: (value) => emit("update:modelValue", value),
});

const filteredOptions = computed(() => {
    const needle = query.value.trim().toLowerCase();
    if (! needle) {
        return props.options;
    }

    return props.options.filter((option) => option.name.toLowerCase().includes(needle));
});

const remove = (id) => {
    selected.value = selected.value.filter((option) => option.id !== id);
};
</script>
