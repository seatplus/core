<template>
  <Badge :variant="variant">
    {{ label }}
  </Badge>
</template>

<script setup>
import { computed } from "vue";
import Badge from "@/Shared/Layout/Badge.vue";

const props = defineProps({
    // The RoleType value: automatic | manual | on-request | opt-in
    type: {
        type: String,
        required: true,
    },
    // Human label (from the role-type metadata / i18n)
    label: {
        type: String,
        required: true,
    },
});

const variant = computed(() => ({
    automatic: "neutral",
    manual: "accent",
    "on-request": "warning",
    "opt-in": "success",
}[props.type] ?? "neutral"));
</script>
