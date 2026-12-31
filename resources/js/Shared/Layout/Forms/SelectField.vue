<template>
  <FormField
    v-bind="wrapperProps"
    :class="$attrs.class"
    :style="$attrs.style"
  >
    <select
      v-model="model"
      v-bind="fieldAttributes($attrs)"
      :class="[fieldClass, { 'pr-16': state !== 'normal' }]"
    >
      <option
        v-if="placeholder"
        value=""
        disabled
      >
        {{ placeholder }}
      </option>
      <slot />
    </select>
    <div
      v-if="state !== 'normal'"
      class="pointer-events-none absolute inset-y-0 right-9 flex items-center"
    >
      <ExclamationCircleIcon
        class="h-5 w-5"
        :class="state === 'error' ? 'text-danger-icon' : 'text-warning-icon'"
        aria-hidden="true"
      />
    </div>
  </FormField>
</template>

<script setup>
import { ExclamationCircleIcon } from '@heroicons/vue/20/solid';
import FormField from '@/Shared/Layout/Forms/FormField.vue';
import { formFieldProps, useFormField } from '@/composables/useFormField';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    ...formFieldProps,
    placeholder: {
        type: String,
        default: '',
    },
});

const model = defineModel({ type: [String, Number], default: '' });

const { state, wrapperProps, fieldAttributes, fieldClass } = useFormField(props);
</script>
