<template>
  <span
    class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
    :class="variantClasses[variant]"
  >
    <slot />
  </span>
</template>

<script setup>
defineProps({
    variant: {
        required: false,
        default: 'neutral',
        type: String,
        validator: variant => [
            'neutral',
            'accent',
            'success',
            'warning',
            'danger',
        ].includes(variant)
    },
});

const variantClasses = {
    neutral: 'bg-surface-strong text-content-secondary',
    accent: 'bg-accent-soft text-accent-soft-content',
    success: 'bg-success-surface text-success-content',
    warning: 'bg-warning-surface text-warning-content',
    danger: 'bg-danger-surface text-danger-content',
};
</script>
