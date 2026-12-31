<template>
  <TextField
    :id="label"
    v-model="model"
    :name="label"
    :label="label"
    :type="type"
    :placeholder="placeholder"
    :error="error"
    :warning="warning"
  >
    <template
      v-if="$slots.label"
      #label
    >
      <slot name="label" />
    </template>
    <template
      v-if="$slots.description"
      #description
    >
      <slot name="description" />
    </template>
  </TextField>
</template>

<script setup>
import TextField from '@/Shared/Layout/Forms/TextField.vue';

defineProps({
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
});

const model = defineModel({ type: String, required: true });
</script>
