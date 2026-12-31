<template>
  <button
    type="button"
    class="inline-flex shrink-0 cursor-pointer items-center justify-center rounded-md p-1 transition-colors duration-150 ease-in-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:opacity-50 aria-expanded:bg-surface-strong aria-expanded:text-content-secondary"
    :class="variantClasses[variant]"
    :aria-label="label"
  >
    <component
      :is="icon"
      :class="buttonSize === 'large' ? 'h-6 w-6' : 'h-5 w-5'"
      aria-hidden="true"
    />
  </button>
</template>

<script setup>
defineProps({
    icon: {
        type: [Object, Function],
        required: true,
    },
    label: {
        type: String,
        required: true,
        validator: label => label.trim() !== '',
    },
    variant: {
        type: String,
        default: 'neutral',
        validator: variant => ['neutral', 'danger'].includes(variant),
    },
    buttonSize: {
        type: String,
        default: 'medium',
        validator: size => ['medium', 'large'].includes(size),
    },
});

const variantClasses = {
    neutral: 'text-content-subtle not-disabled:hover:text-content-muted',
    danger: 'text-content-subtle not-disabled:hover:text-danger-icon',
};
</script>
