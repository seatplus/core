<template>
  <Card>
    <ComboboxField
      id="wallet-ref-type-filter"
      v-model:query="query"
      :label="trans('Filter journal entries')"
      name="wallet-ref-type-filter"
      :placeholder="trans('Search entry types…')"
      :button-label="trans('Show entry types')"
      :empty-text="trans('No matching entry types')"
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
        :name="typeName(name)"
        @remove="remove"
      />
    </div>
  </Card>
</template>

<script setup>
import { computed, ref } from "vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import ComboboxField from "@/Shared/Layout/Forms/ComboboxField.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useWalletJournalTypes } from "@/composables/useWalletJournalTypes";
import DismissibleButton from "@/Shared/Layout/Buttons/DismissibleButton.vue";
import { useTranslations } from "@/composables/useTranslations";

const { typeName } = useWalletJournalTypes()
const { numberLocale } = useLocaleFormat()
const { trans } = useTranslations()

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

const normalize = (text) => text.toLowerCase().replaceAll('_', ' ')

const options = computed(() => {
    const needle = normalize(query.value.trim())

    return props.refTypes
        .filter((type) => ! props.modelValue.includes(type))
        .map((type) => ({ id: type, name: typeName(type) }))
        .filter(({ id, name }) => [id, name].some((text) => normalize(text).includes(needle)))
        .sort((a, b) => a.name.localeCompare(b.name, numberLocale()))
})

function add(option) {
    emit('update:modelValue', [...props.modelValue, option.id])
    query.value = ''
}

function remove(name) {
    emit('update:modelValue', props.modelValue.filter((type) => type !== name))
}
</script>
