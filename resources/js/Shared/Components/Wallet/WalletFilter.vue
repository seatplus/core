<template>
  <Card>
    <div class="space-y-2">
      <label
        for="wallet-ref-type-filter"
        class="block text-sm font-medium text-content-secondary"
      >
        Filter journal entries
      </label>
      <div class="relative">
        <input
          id="wallet-ref-type-filter"
          ref="input"
          v-model="query"
          type="text"
          name="wallet-ref-type-filter"
          placeholder="Search entry types…"
          autocomplete="off"
          role="combobox"
          aria-autocomplete="list"
          :aria-expanded="isOpen"
          :aria-controls="isOpen ? listId : undefined"
          :aria-activedescendant="isOpen && filteredOptions.length ? optionId(activeIndex) : undefined"
          :disabled="disabled"
          class="disabled:bg-surface-muted shadow-xs focus:ring-focus focus:border-focus block w-full pr-10 sm:text-sm border-line-strong rounded-md"
          @input="open"
          @blur="isOpen = false"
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
          @click="toggle"
        >
          <ChevronUpDownIcon
            class="h-5 w-5"
            aria-hidden="true"
          />
        </button>
      </div>

      <!-- In the flow, because the card would clip a popover. -->
      <ul
        v-if="isOpen && filteredOptions.length"
        :id="listId"
        ref="list"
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
import { computed, nextTick, ref, useId } from "vue";
import { ChevronUpDownIcon } from "@heroicons/vue/20/solid";
import Card from "../../Layout/Cards/Card.vue";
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

const listId = useId()
const input = ref(null)
const list = ref(null)
const query = ref('')
const isOpen = ref(false)
const activeIndex = ref(0)

const optionId = (index) => `${listId}-${index}`
const label = (refType) => refType.replaceAll('_', ' ')

const filteredOptions = computed(() => {
    const needle = label(query.value.trim().toLowerCase())

    return props.refTypes
        .filter((type) => ! props.modelValue.includes(type))
        .filter((type) => label(type.toLowerCase()).includes(needle))
})

function open() {
    isOpen.value = true
    activeIndex.value = 0
}

function toggle() {
    input.value.focus()

    if (isOpen.value) {
        isOpen.value = false
        return
    }

    open()
}

async function moveActive(step) {
    if (! isOpen.value) {
        open()
        return
    }

    activeIndex.value = Math.max(0, Math.min(activeIndex.value + step, filteredOptions.value.length - 1))
    await nextTick()
    list.value?.children[activeIndex.value]?.scrollIntoView({ block: 'nearest' })
}

// Headless UI moves the active option a frame later, so a quick Enter after an arrow key would select nothing.
function onKeydown(event) {
    if (event.isComposing) {
        return
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault()
        moveActive(event.key === 'ArrowDown' ? 1 : -1)
        return
    }

    if (! isOpen.value) {
        return
    }

    if (event.key === 'Escape') {
        event.preventDefault()
        isOpen.value = false
        return
    }

    const option = filteredOptions.value[activeIndex.value]

    if (event.key === 'Enter' && option) {
        event.preventDefault()
        select(option)
    }
}

function select(option) {
    emit('update:modelValue', [...props.modelValue, option])
    query.value = ''
    isOpen.value = false
}

function remove(name) {
    emit('update:modelValue', props.modelValue.filter((type) => type !== name))
}
</script>
