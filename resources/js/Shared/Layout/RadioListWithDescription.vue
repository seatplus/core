<template>
  <RadioGroup v-model="selected">
    <RadioGroupLabel class="sr-only">
      {{ title || trans('Options') }}
    </RadioGroupLabel>
    <div class="bg-surface-raised rounded-md -space-y-px">
      <RadioGroupOption
        v-for="(setting, settingIdx) in options"
        :key="setting.title"
        v-slot="{ checked }"
        as="template"
        :value="setting"
      >
        <div :class="[settingIdx === 0 ? 'rounded-tl-md rounded-tr-md' : '', settingIdx === options.length - 1 ? 'rounded-bl-md rounded-br-md' : '', checked ? 'bg-accent-soft border-accent-soft-hover z-10' : 'border-line', 'relative border p-4 flex cursor-pointer focus-visible:z-20 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus']">
          <span
            :class="[checked ? 'bg-accent-solid border-transparent' : 'bg-surface-raised border-content-muted', 'h-4 w-4 mt-0.5 rounded-full border flex items-center justify-center shrink-0']"
            aria-hidden="true"
          >
            <span
              v-if="checked"
              class="rounded-full bg-solid-content w-1.5 h-1.5"
            />
          </span>
          <div class="ml-3 flex flex-col">
            <RadioGroupLabel
              as="span"
              :class="[checked ? 'text-accent-soft-content' : 'text-content', 'block text-sm font-medium capitalize']"
            >
              {{ setting.title }}
            </RadioGroupLabel>
            <RadioGroupDescription
              as="span"
              :class="[checked ? 'text-accent-soft-content' : 'text-content-muted', 'block text-sm']"
            >
              {{ setting.description }}
            </RadioGroupDescription>
          </div>
        </div>
      </RadioGroupOption>
    </div>
  </RadioGroup>
</template>

<script setup>
import {ref, watch} from 'vue'
import { RadioGroup, RadioGroupDescription, RadioGroupLabel, RadioGroupOption } from '@headlessui/vue'
import {findIndex} from "lodash";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
  options: {
    type: Array,
    default: () => []
  },
  title: {
    type: String,
    default: ''
  },
  modelValue: {
    type: Number,
    default: 0
  }
})

const emit = defineEmits(['update:modelValue'])

const selected = ref(props.options[props.modelValue])

watch(selected, (newValue) => {
  emit('update:modelValue', findIndex(props.options, newValue))
})
</script>
