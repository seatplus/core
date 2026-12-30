<template>
  <Card>
    <div class="space-y-2">
      <label
        for="wallet-ref-type-filter"
        class="block text-sm font-medium text-content-secondary"
      >
        Filter journal entries
      </label>
      <div
        ref="root"
        class="space-y-2"
      >
        <div class="relative">
          <input
            id="wallet-ref-type-filter"
            ref="input"
            v-model="query"
            v-bind="inputAttributes"
            type="text"
            name="wallet-ref-type-filter"
            placeholder="Search entry types…"
            :disabled="disabled"
            class="disabled:bg-surface-muted shadow-xs focus:ring-focus focus:border-focus block w-full pr-10 sm:text-sm border-line-strong rounded-md"
            @input="open"
            @keydown="onKeydown"
          >
          <button
            type="button"
            tabindex="-1"
            aria-label="Show entry types"
            :aria-expanded="isOpen"
            :disabled="disabled"
            class="absolute inset-y-0 right-0 flex cursor-pointer items-center px-2 text-content-subtle hover:text-content-muted disabled:cursor-not-allowed"
            @mousedown.prevent
            @click="toggleFromButton"
          >
            <ChevronUpDownIcon
              class="h-5 w-5"
              aria-hidden="true"
            />
          </button>
        </div>

        <!-- In the flow, because the card would clip a popover. -->
        <ul
          v-if="hasList"
          :id="listId"
          role="listbox"
          aria-label="Entry types"
          class="max-h-40 overflow-auto rounded-md border border-line divide-y divide-line text-sm"
          @mousedown.prevent
        >
          <li
            v-for="(option, index) in filteredOptions"
            :id="optionId(index)"
            :key="option"
            role="option"
            :aria-selected="index === activeIndex"
            class="px-3 py-2 cursor-pointer"
            :class="index === activeIndex ? 'bg-accent-solid text-solid-content' : 'text-content'"
            @mousemove="activeIndex = index"
            @click="select(option)"
          >
            {{ label(option) }}
          </li>
        </ul>
        <p
          v-else-if="isOpen"
          role="status"
          class="text-sm text-content-muted"
        >
          No matching entry types
        </p>
      </div>

      <div
        v-if="modelValue.length"
        class="flex flex-wrap gap-1"
      >
        <DismissibleButton
          v-for="name in modelValue"
          :id="name"
          :key="name"
          :name="label(name)"
          @remove="remove"
        />
      </div>
    </div>
  </Card>
</template>

<script setup>
import { computed, ref } from "vue";
import { ChevronUpDownIcon } from "@heroicons/vue/20/solid";
import Card from "../../Layout/Cards/Card.vue";
import DismissibleButton from "@/Shared/Layout/Buttons/DismissibleButton.vue";
import { useCombobox } from "@/composables/useCombobox";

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

const root = ref(null)
const input = ref(null)
const query = ref('')

const label = (refType) => refType.replaceAll('_', ' ')

const filteredOptions = computed(() => {
    const needle = label(query.value.trim().toLowerCase())

    return props.refTypes
        .filter((type) => ! props.modelValue.includes(type))
        .filter((type) => label(type.toLowerCase()).includes(needle))
})

const { listId, isOpen, hasList, activeIndex, optionId, inputAttributes, open, toggle, select, onKeydown } = useCombobox({
    root,
    options: filteredOptions,
    onSelect: (option) => {
        emit('update:modelValue', [...props.modelValue, option])
        query.value = ''
    },
})

function toggleFromButton() {
    input.value.focus()
    toggle()
}

function remove(name) {
    emit('update:modelValue', props.modelValue.filter((type) => type !== name))
}
</script>
