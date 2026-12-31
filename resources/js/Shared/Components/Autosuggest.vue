<template>
  <div ref="root">
    <label
      v-if="label"
      :for="label"
      class="block text-sm font-medium text-content-secondary"
    >
      {{ label }}
    </label>
    <input
      :id="label"
      ref="input"
      v-model="query"
      v-bind="inputAttributes"
      type="text"
      :name="label"
      :aria-label="label ?? placeholder"
      class="mt-1 block w-full rounded-md border-line-strong shadow-xs focus:border-focus focus:ring-focus sm:text-sm"
      :placeholder="placeholder"
      @click="toggle"
      @keydown="onKeydown"
      @keyup.delete="handleBackspace"
    >
    <div
      v-if="isOpen"
      class="relative z-10 mt-1 max-h-60 overflow-auto rounded-md bg-surface-overlay py-1 text-base shadow-lg ring-1 ring-line sm:text-sm"
      @mousedown.prevent
    >
      <ul
        v-if="hasList"
        :id="listId"
        role="listbox"
        :aria-label="label ?? placeholder"
      >
        <li
          v-for="(option, index) in options"
          :id="optionId(index)"
          :key="`${option.category}-${option.id}`"
          role="option"
          :aria-selected="index === activeIndex"
          class="relative cursor-default select-none py-2 pl-8 pr-4"
          :class="index === activeIndex ? 'bg-accent-solid text-solid-content' : 'text-content'"
          @mousemove="activeIndex = index"
          @click="select(option)"
        >
          <EntityBlock
            v-if="option.hasEveImage"
            :entity="option"
            class="block truncate"
            :image-size="5"
            :name-class="isSelected(option) ? 'font-semibold' : 'font-normal'"
          />
          <div
            v-else
            :class="isSelected(option) ? 'font-semibold' : 'font-normal'"
          >
            {{ option.name }}
          </div>
          <span
            v-if="isSelected(option)"
            class="absolute inset-y-0 left-0 flex items-center pl-1.5"
            :class="index === activeIndex ? 'text-solid-content' : 'text-accent'"
          >
            <CheckIcon
              class="h-5 w-5"
              aria-hidden="true"
            />
          </span>
        </li>
      </ul>
      <p
        v-else
        role="status"
        class="px-3 py-2 text-sm text-content-muted"
      >
        No results found
      </p>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import {CheckIcon} from "@heroicons/vue/20/solid";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import { useHttp } from "@inertiajs/vue3";
import { typesOrGroupsOrCategories } from "@/actions/Seatplus/Web/Http/Controllers/Shared/HelperController";
import { useCombobox } from "@/composables/useCombobox";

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

const root = ref(null)
const input = ref(null)
const selected = ref(null)
const query = ref('')
const suggestions = ref([])

const options = computed(() => _.isArray(suggestions.value) ? suggestions.value : _.get(suggestions.value, 'data', []))

const { listId, isOpen, hasList, activeIndex, optionId, inputAttributes, close, toggle, select, onKeydown } = useCombobox({
    root,
    options,
    canOpen: () => options.value.length > 0,
    onSelect: (option) => {
        if (props.clearOnSelect) {
            suggestions.value = []
            query.value = ''
        } else {
            selected.value = option
            query.value = option.name
        }

        emit('selected', option.id)
        emit('selectedObject', option)
    },
})

const isSelected = (option) => option.id === selected.value?.id

function handleBackspace() {
    if (query.value.length > 2)
        return;

    close()
    suggestions.value = []

    if (selected.value) {
        selected.value = null
        query.value = ''
        emit('selectedObject', null)
    }

    emit('selected', null)
}

watch(query, async (newQuery) => {
    // In case of a select, the query gets updated, we need to prevent the suggestions from showing again.
    if (newQuery === selected.value?.name || newQuery.length <= 2) {
        return;
    }

    const result = await http.get(typesOrGroupsOrCategories.url({ query: { search: newQuery } }))

    if (query.value !== newQuery) {
        return;
    }

    suggestions.value = result

    // The list would stay open behind a user who has left the field.
    if (document.activeElement === input.value) {
        isOpen.value = true
    }
})
</script>
