<template>
  <div class="p-[37px]">
    <PageHeader>Example Plugin</PageHeader>
    <p>{{ greeting }}</p>
  </div>
</template>

<script setup>
import PageHeader from '@/Shared/Layout/PageHeader.vue';

defineProps({
    greeting: {
        type: String,
        required: true,
    },
});
</script>
