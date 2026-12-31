<template>
  <Button :variant="secondary ? 'secondary' : 'primary'">
    <slot />
  </Button>
</template>

<script setup>
import Button from '@/Shared/Layout/Button.vue';

defineProps({
    secondary: {
        type: Boolean,
        default: false,
    },
});
</script>
