<template>
  <div>
    <label
      :for="$props.for"
      class="block text-sm font-medium leading-5 text-content-secondary capitalize"
    >{{ label }}</label>
    <slot />
  </div>
</template>

<script setup>
defineProps({
    for: {
        type: String,
        required: true
    },
    label: {
        type: String,
        required: true
    }
});
</script>
