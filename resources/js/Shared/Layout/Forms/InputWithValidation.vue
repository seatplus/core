<template>
  <div>
    <slot name="label">
      <label
        :for="label"
        class="block text-sm font-medium text-content-secondary"
      >{{ label }}</label>
    </slot>
    <div class="relative mt-1 rounded-md shadow-xs">
      <input
        :id="label"
        :type="type"
        :name="label"
        :value="modelValue"
        :class="[
          'block w-full rounded-md pr-10 sm:text-sm',
          {'border-danger-line text-danger-content focus:border-danger-solid focus:ring-danger-solid' : error},
          {'border-warning-line text-warning-content focus:border-warning-icon focus:ring-warning-icon' : warning && !error},
          {'border-line-strong shadow-xs focus:border-focus focus:ring-focus' : isNormal},
        ]"
        :placeholder="placeholder"
        :aria-invalid="error ? true : undefined"
        :aria-describedby="description ? descriptionId : undefined"
        @input="emit('update:modelValue', $event.target.value)"
      >
      <div
        v-if="error || warning"
        class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3"
      >
        <ExclamationCircleIcon
          class="h-5 w-5"
          :class="error ? 'text-danger-icon' : 'text-warning-icon'"
          aria-hidden="true"
        />
      </div>
    </div>
    <slot name="description">
      <p
        v-show="error || warning"
        :id="descriptionId"
        class="mt-2 text-sm"
        :class="error ? 'text-danger-content' : 'text-warning-content-muted'"
      >
        {{ description }}
      </p>
    </slot>
  </div>
</template>

<script setup>
import {ExclamationCircleIcon} from '@heroicons/vue/20/solid'
import {computed, useId} from "vue";

const props = defineProps({
    modelValue: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    type: {
        type: String,
        required: false,
        default: 'text',
        validator(value) {
            return ['text', 'email', 'password'].includes(value)
        }
    },
    placeholder: {
        type: String,
        required: false,
        default: '',
    },
    error: {
        type: String,
        required: false,
        default: '',
    },
    warning: {
        type: String,
        required: false,
        default: '',
    },
})

const emit = defineEmits(['update:modelValue'])
const descriptionId = useId()
const isNormal = computed(() => !props.error && !props.warning)
const description = computed(() => {
    let arr = [props.error, props.warning]

    return arr.filter((item) => item !== '').join(' ')
})

</script>
