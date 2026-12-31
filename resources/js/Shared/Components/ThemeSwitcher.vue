<template>
  <RadioGroup
    v-model="theme"
    class="flex rounded-md bg-surface p-1"
  >
    <RadioGroupLabel class="sr-only">
      {{ trans('Appearance') }}
    </RadioGroupLabel>
    <RadioGroupOption
      v-for="option in options"
      :key="option.value"
      v-slot="{ checked }"
      :value="option.value"
      :data-test="`theme-${option.value}`"
      class="flex-1 cursor-pointer rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
    >
      <span :class="[checked ? 'bg-surface-overlay text-content shadow-xs' : 'text-content-muted hover:text-content', 'flex items-center justify-center gap-2 rounded-sm py-1.5 text-sm font-medium']">
        <component
          :is="option.icon"
          class="h-5 w-5"
          aria-hidden="true"
        />
        {{ option.label }}
      </span>
    </RadioGroupOption>
  </RadioGroup>
</template>

<script setup>
import { RadioGroup, RadioGroupLabel, RadioGroupOption } from '@headlessui/vue';
import { ComputerDesktopIcon, MoonIcon, SunIcon } from '@heroicons/vue/24/outline';
import { computed } from 'vue';
import { useTheme } from '@/composables/useTheme';
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const { theme } = useTheme();

const options = computed(() => [
    { value: 'light', label: trans('Light'), icon: SunIcon },
    { value: 'dark', label: trans('Dark'), icon: MoonIcon },
    { value: 'auto', label: trans('System'), icon: ComputerDesktopIcon },
]);
</script>
