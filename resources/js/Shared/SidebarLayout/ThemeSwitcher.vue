<template>
  <RadioGroup
    v-model="theme"
    class="flex rounded-md bg-sidebar-active p-0.5"
  >
    <RadioGroupLabel class="sr-only">
      Theme
    </RadioGroupLabel>
    <RadioGroupOption
      v-for="option in options"
      :key="option.value"
      v-slot="{ checked }"
      :value="option.value"
      :data-test="`theme-${option.value}`"
      class="flex-1 cursor-pointer rounded-sm focus:outline-hidden focus-visible:ring-2 focus-visible:ring-indigo-400"
    >
      <span
        :class="[checked ? 'bg-gray-500 text-white' : 'text-gray-300 hover:text-white', 'flex items-center justify-center rounded-sm py-1.5']"
        :title="option.label"
      >
        <component
          :is="option.icon"
          class="h-5 w-5"
          aria-hidden="true"
        />
        <span class="sr-only">{{ option.label }}</span>
      </span>
    </RadioGroupOption>
  </RadioGroup>
</template>

<script setup>
import { RadioGroup, RadioGroupLabel, RadioGroupOption } from '@headlessui/vue';
import { ComputerDesktopIcon, MoonIcon, SunIcon } from '@heroicons/vue/24/outline';
import { useTheme } from '@/composables/useTheme';

const { theme } = useTheme();

const options = [
    { value: 'light', label: 'Light', icon: SunIcon },
    { value: 'dark', label: 'Dark', icon: MoonIcon },
    { value: 'auto', label: 'System', icon: ComputerDesktopIcon },
];
</script>
