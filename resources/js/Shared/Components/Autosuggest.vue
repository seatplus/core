<template>
  <Listbox v-model="selected">
    <ListboxLabel
      v-if="label"
      :for="label"
      class="block text-sm font-medium text-content-secondary"
    >
      {{ label }}
    </ListboxLabel>
    <input
      :id="label"
      v-model="query"
      type="text"
      :name="label"
      :aria-label="label ?? placeholder"
      autocomplete="off"
      class="mt-1 block w-full rounded-md border-line-strong shadow-xs focus:border-focus focus:ring-focus sm:text-sm"
      :placeholder="placeholder"
      @click="toggle"
      @keyup.delete="handleBackspace"
    >
    <div v-show="open">
      <div
        class="absolute inset-0 bg-transparent"
        @click="open = false"
      />
      <ListboxOptions
        static
        class="relative z-10 mt-1 max-h-60 overflow-auto rounded-md bg-surface-overlay py-1 text-base shadow-lg ring-1 ring-line focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus sm:text-sm"
      >
        <li
          v-if="! options.length"
          class="px-3 py-2 text-sm text-content-muted"
        >
          No results found
        </li>
        <ListboxOption
          v-for="option in options"
          :key="`${option.category}-${option.id}`"
          v-slot="{ selected: isSelected }"
          :value="option"
          class="group relative cursor-default select-none py-2 pl-8 pr-4 text-content hover:bg-accent-solid hover:text-solid-content"
        >
          <EntityBlock
            v-if="option.hasEveImage"
            :entity="option"
            class="block truncate"
            :image-size="5"
            :name-class="isSelected ? 'font-semibold' : 'font-normal'"
          />
          <div
            v-else
            :class="isSelected ? 'font-semibold' : 'font-normal'"
          >
            {{ option.name }}
          </div>
          <span
            v-show="isSelected"
            class="absolute inset-y-0 left-0 flex items-center pl-1.5 text-accent group-hover:text-solid-content"
          >
            <CheckIcon
              class="h-5 w-5"
              aria-hidden="true"
            />
          </span>
        </ListboxOption>
      </ListboxOptions>
    </div>
  </Listbox>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import {CheckIcon} from "@heroicons/vue/20/solid";
import {
    Listbox,
    ListboxOptions,
    ListboxOption,
    ListboxLabel
} from '@headlessui/vue'
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import { useHttp } from "@inertiajs/vue3";
import { typesOrGroupsOrCategories } from "@/actions/Seatplus/Web/Http/Controllers/Shared/HelperController";

defineProps({
    label: {
        required: false,
        type: String,
        default: null
    },
    placeholder: {
        required: true,
        type: String
    }
});

const emit = defineEmits(['selected', 'selectedObject']);

const http = useHttp({});

const selected = ref(null)
const query = ref('')
const suggestions = ref([])
const open = ref(false)

const options = computed(() => _.isArray(suggestions.value) ? suggestions.value : _.get(suggestions.value, 'data', []))

function toggle() {
    if (options.value.length > 0)
        open.value = !open.value
}

function handleBackspace() {
    if (query.value.length > 2)
        return;

    open.value = false
    suggestions.value = []
    selected.value = null
    emit('selected', null)
}

watch(query, (newQuery) => {

    if (newQuery === undefined) {
        return;
    }

    // In case of a select, the query gets updated, we need to prevent the suggestions from showing again.
    if (newQuery === _.get(selected.value, 'name')) {
        return;
    }

    if (newQuery.length <= 2)
        return;

    return http.get(typesOrGroupsOrCategories.url({ query: { search: newQuery } }))
        .then((result) => {
            suggestions.value = result

            open.value = true
        })
})

watch(selected, (newValue) => {
    query.value = _.get(newValue, 'name', '')
    open.value = false
    emit('selected', _.get(newValue, 'id'))
    emit('selectedObject', newValue)
})
</script>
