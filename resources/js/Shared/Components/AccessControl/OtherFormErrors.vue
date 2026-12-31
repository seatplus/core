<template>
  <p
    v-if="message"
    role="alert"
    class="text-sm text-danger-content"
  >
    {{ message }}
  </p>
</template>

<script setup>
import { computed } from "vue";
import { firstError } from "@/Functions/firstError";

const props = defineProps({
    errors: { type: Object, required: true },
});

// The name field shows its own error, every other key (affiliated.0.entity_id, …) belongs to no field.
const message = computed(() => {
    const otherError = Object.entries(props.errors).find(([field]) => field !== "name");

    return otherError ? firstError(otherError[1]) : null;
});
</script>
