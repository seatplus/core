<template>
  <div>
    <Combobox
      v-model="selected"
      as="div"
      multiple
      by="id"
    >
      <ComboboxLabel class="block text-sm font-medium leading-5 text-content-secondary">
        {{ label }}
      </ComboboxLabel>
      <div class="mt-1 relative z-20">
        <ComboboxInput
          :id="inputId"
          class="block w-full rounded-md border-line-strong pr-10 shadow-xs focus:border-focus focus:ring-focus sm:text-sm"
          :placeholder="placeholder"
          :display-value="() => ''"
          autocomplete="off"
          @change="query = $event.target.value"
        />
        <ComboboxButton class="absolute inset-y-0 right-0 flex items-center pr-2">
          <ChevronUpDownIcon
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </ComboboxButton>

        <transition
          leave-active-class="transition ease-in duration-100"
          leave-from-class="opacity-100"
          leave-to-class="opacity-0"
          @after-leave="query = ''"
        >
          <ComboboxOptions class="absolute z-20 mt-1 max-h-60 w-full overflow-auto rounded-md bg-surface-overlay py-1 text-base shadow-lg ring-1 ring-line sm:text-sm">
            <div
              v-if="! filteredOptions.length"
              class="px-3 py-2 text-sm text-content-muted select-none"
            >
              {{ options.length ? 'No match' : emptyLabel }}
            </div>
            <ComboboxOption
              v-for="option in filteredOptions"
              :key="option.id"
              v-slot="{ active, selected: isSelected }"
              :value="option"
              as="template"
            >
              <li :class="[active ? 'bg-accent-solid text-solid-content' : 'text-content', 'cursor-default select-none relative py-2 pl-8 pr-4']">
                <span :class="[isSelected ? 'font-semibold' : 'font-normal', 'block truncate']">
                  {{ option.name }}
                </span>
                <span
                  v-if="isSelected"
                  :class="[active ? 'text-solid-content' : 'text-accent', 'absolute inset-y-0 left-0 flex items-center pl-1.5']"
                >
                  <CheckIcon
                    class="h-5 w-5"
                    aria-hidden="true"
                  />
                </span>
              </li>
            </ComboboxOption>
          </ComboboxOptions>
        </transition>
      </div>
    </Combobox>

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
import { Combobox, ComboboxButton, ComboboxInput, ComboboxLabel, ComboboxOption, ComboboxOptions } from "@headlessui/vue";
import { CheckIcon, ChevronUpDownIcon } from "@heroicons/vue/20/solid";
import DismissibleButton from "@/Shared/Layout/Buttons/DismissibleButton.vue";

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
        default: "Search…",
    },
    emptyLabel: {
        type: String,
        default: "None available",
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
