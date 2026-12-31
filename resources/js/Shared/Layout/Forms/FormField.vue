<template>
  <div>
    <slot name="label">
      <label
        v-if="!hideLabel"
        :for="id"
        class="block text-sm font-medium text-content-secondary"
      >{{ label }}</label>
    </slot>
    <p
      v-if="help"
      :id="`${id}-help`"
      class="mt-1 text-sm text-content-muted"
    >
      {{ help }}
    </p>
    <div :class="['relative', { 'mt-1': !hideLabel && !help, 'mt-2': help }]">
      <slot />
    </div>
    <slot name="description">
      <p
        v-if="message"
        :id="`${id}-${state}`"
        :role="state === 'error' ? 'alert' : undefined"
        class="mt-2 text-sm"
        :class="state === 'error' ? 'text-danger-content' : 'text-warning-content-muted'"
      >
        {{ message }}
      </p>
    </slot>
  </div>
</template>

<script setup>
defineProps({
    id: {
        type: String,
        required: true,
    },
    label: {
        type: String,
        required: true,
    },
    hideLabel: {
        type: Boolean,
        default: false,
    },
    help: {
        type: String,
        default: '',
    },
    message: {
        type: String,
        default: '',
    },
    state: {
        type: String,
        default: 'normal',
        validator: state => ['normal', 'warning', 'error'].includes(state),
    },
});
</script>
