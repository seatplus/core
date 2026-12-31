<template>
  <FormField
    v-bind="wrapperProps"
    :class="$attrs.class"
    :style="$attrs.style"
  >
    <textarea
      v-model="model"
      rows="3"
      v-bind="fieldAttributes($attrs)"
      :class="fieldClass"
    />
  </FormField>
</template>

<script setup>
import FormField from '@/Shared/Layout/Forms/FormField.vue';
import { formFieldProps, useFormField } from '@/composables/useFormField';

defineOptions({ inheritAttrs: false });

const props = defineProps(formFieldProps);

const model = defineModel({ type: String, default: '' });

const { wrapperProps, fieldAttributes, fieldClass } = useFormField(props);
</script>
