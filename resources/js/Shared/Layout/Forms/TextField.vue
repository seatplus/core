<template>
  <FormField
    v-bind="wrapperProps"
    :class="$attrs.class"
    :style="$attrs.style"
  >
    <template
      v-if="$slots.label"
      #label
    >
      <slot name="label" />
    </template>
    <div
      v-if="icon"
      class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3"
    >
      <component
        :is="icon"
        class="h-5 w-5 text-content-subtle"
        aria-hidden="true"
      />
    </div>
    <input
      ref="input"
      v-model="model"
      v-bind="fieldAttributes($attrs)"
      :type="type"
      :class="[fieldClass, { 'pl-10': icon, 'pr-10': $slots.trailing || state !== 'normal' }]"
    >
    <div
      v-if="$slots.trailing"
      class="absolute inset-y-0 right-0 flex items-center pr-2"
    >
      <slot name="trailing" />
    </div>
    <div
      v-else-if="state !== 'normal'"
      class="pointer-events-none absolute inset-y-0 right-0 flex items-center pr-3"
    >
      <ExclamationCircleIcon
        class="h-5 w-5"
        :class="state === 'error' ? 'text-danger-icon' : 'text-warning-icon'"
        aria-hidden="true"
      />
    </div>
    <template
      v-if="$slots.description"
      #description
    >
      <slot name="description" />
    </template>
  </FormField>
</template>

<script setup>
import { ref } from 'vue';
import { ExclamationCircleIcon } from '@heroicons/vue/20/solid';
import FormField from '@/Shared/Layout/Forms/FormField.vue';
import { formFieldProps, useFormField } from '@/composables/useFormField';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    ...formFieldProps,
    type: {
        type: String,
        default: 'text',
        validator: type => ['text', 'search', 'email', 'password'].includes(type),
    },
    icon: {
        type: [Object, Function],
        default: null,
    },
});

const model = defineModel({ type: [String, Number], default: '' });

const input = ref(null);
const { state, wrapperProps, fieldAttributes, fieldClass } = useFormField(props);

defineExpose({ input });
</script>
