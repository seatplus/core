<template>
  <ComboboxField
    :model-value="selected"
    :class="[$attrs.class, { 'mt-1': ! label }]"
    :style="$attrs.style"
    :query="query"
    open-on-click
    :label="label ?? placeholder"
    :hide-label="! label"
    :name="label"
    :placeholder="placeholder"
    :options="options"
    :option-key="(option) => `${option.category}-${option.id}`"
    :empty-text="hasAnswer ? trans('No results found') : ''"
    @update:query="search"
    @update:model-value="select"
  >
    <template #option="{ option, selected: isSelected }">
      <EntityBlock
        v-if="option.hasEveImage"
        :entity="option"
        class="block truncate"
        :image-size="5"
        :name-class="isSelected ? 'font-semibold' : 'font-normal'"
      />
      <template v-else>
        {{ option.name }}
      </template>
    </template>
  </ComboboxField>
</template>

<script setup>
import { computed, ref } from "vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import { useHttp } from "@inertiajs/vue3";
import { typesOrGroupsOrCategories } from "@/actions/Seatplus/Web/Http/Controllers/Shared/HelperController";
import ComboboxField from "@/Shared/Layout/Forms/ComboboxField.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

// A v-model from a parent would reach the field below and receive the whole option.
defineOptions({ inheritAttrs: false });

const props = defineProps({
    label: {
        required: false,
        type: String,
        default: null
    },
    placeholder: {
        required: true,
        type: String
    },
    clearOnSelect: {
        required: false,
        type: Boolean,
        default: false
    }
});

const emit = defineEmits(['selected', 'selectedObject']);

const http = useHttp({});

const selected = ref(null)
const query = ref('')
const suggestions = ref([])
const hasAnswer = ref(false)

const options = computed(() => _.isArray(suggestions.value) ? suggestions.value : _.get(suggestions.value, 'data', []))

function clearResults() {
    suggestions.value = []
    hasAnswer.value = false
}

function select(option) {
    if (props.clearOnSelect) {
        clearResults()
        query.value = ''
    } else {
        selected.value = option
        query.value = option.name
    }

    emit('selected', option.id)
    emit('selectedObject', option)
}

async function search(newQuery) {
    const isShorter = newQuery.length < query.value.length
    query.value = newQuery

    if (newQuery.length <= 2) {
        clearResults()

        if (isShorter) {
            clearSelection()
        }

        return
    }

    const result = await http.get(typesOrGroupsOrCategories.url({ query: { search: newQuery } }))

    if (query.value !== newQuery) {
        return
    }

    suggestions.value = result
    hasAnswer.value = true
}

function clearSelection() {
    if (selected.value) {
        selected.value = null
        query.value = ''
        emit('selectedObject', null)
    }

    emit('selected', null)
}
</script>
