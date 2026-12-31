<template>
  <!-- hand-built: a switch is a block of its own -->
  <button
    type="button"
    role="switch"
    :aria-checked="modelValue"
    :class="modelValue ? ['border-transparent', bgClass] : 'border-content-muted bg-surface'"
    class="inline-flex shrink-0 items-center h-6 w-11 border-2 rounded-full cursor-pointer transition-colors ease-in-out duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
    @click="toggle"
  >
    <span
      aria-hidden="true"
      :class="modelValue ? 'translate-x-5.5 bg-solid-content' : 'translate-x-0.5 bg-content-muted'"
      class="h-4 w-4 rounded-full transition ease-in-out duration-200"
    />
  </button>
</template>

<script setup>
const props = defineProps({
    bgClass: {
        type: String,
        default: 'bg-accent-solid'
    },
    modelValue: {
        type: Boolean,
        default: false
    }
});

const emit = defineEmits(['update:modelValue']);

function toggle() {
    emit('update:modelValue', !props.modelValue);
}
</script>
