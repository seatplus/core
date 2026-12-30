<!-- This example requires Tailwind CSS v2.0+ -->
<template>
  <Listbox
    v-model="selectedOption"
    as="div"
  >
    <ListboxLabel
      v-if="listLabel"
      class="block text-sm font-medium text-content-secondary"
    >
      {{ listLabel }}
    </ListboxLabel>
    <div class="mt-1 relative">
      <ListboxButton class="relative w-full bg-surface-raised border border-line-strong rounded-md shadow-xs pl-3 pr-10 py-2 text-left cursor-default focus:outline-hidden focus:ring-1 focus:ring-focus focus:border-focus sm:text-sm">
        <span class="flex items-center">
          <EveImage
            :object="selectedOption"
            tailwind_class="shrink-0 h-6 w-6 rounded-full"
          />
          <span class="ml-3 block truncate">{{ selectedOption.name }}</span>
        </span>
        <span class="ml-3 absolute inset-y-0 right-0 flex items-center pr-2 pointer-events-none">
          <ChevronUpDownIcon
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </span>
      </ListboxButton>

      <transition
        leave-active-class="transition ease-in duration-100"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <ListboxOptions class="absolute z-10 mt-1 w-full bg-surface-overlay shadow-lg max-h-56 rounded-md py-1 text-base ring-1 ring-black/5 dark:ring-white/10 overflow-auto focus:outline-hidden sm:text-sm">
          <ListboxOption
            v-for="option in options"
            :key="option.id"
            v-slot="{ active, selected: isSelected }"
            as="template"
            :value="option"
          >
            <li :class="[active ? 'text-white bg-accent-solid' : 'text-content', 'cursor-default select-none relative py-2 pl-3 pr-9']">
              <div class="flex items-center">
                <EveImage
                  :object="option"
                  tailwind_class="shrink-0 h-6 w-6 rounded-full"
                />
                <span :class="[isSelected ? 'font-semibold' : 'font-normal', 'ml-3 block truncate']">
                  {{ option.name }}
                </span>
              </div>

              <span
                v-if="isSelected"
                :class="[active ? 'text-white' : 'text-accent', 'absolute inset-y-0 right-0 flex items-center pr-4']"
              >
                <CheckIcon
                  class="h-5 w-5"
                  aria-hidden="true"
                />
              </span>
            </li>
          </ListboxOption>
        </ListboxOptions>
      </transition>
    </div>
  </Listbox>
</template>

<script setup>
import {ref, watch} from 'vue'
import { Listbox, ListboxButton, ListboxLabel, ListboxOption, ListboxOptions } from '@headlessui/vue'
import { CheckIcon, ChevronUpDownIcon } from '@heroicons/vue/20/solid'
import EveImage from "../EveImage.vue";

const props = defineProps({
    listLabel: {
        required: false,
        type: String,
        default: null
    },
    selected: {
        required: true,
        type: Object
    },
    options: {
        required: true,
        type: Array
    }
});

const emit = defineEmits(['update:selected']);

const selectedOption = ref(_.find(props.options, option =>_.isEqual(option, props.selected)))

watch(selectedOption, (newValue) => emit('update:selected',newValue))
</script>