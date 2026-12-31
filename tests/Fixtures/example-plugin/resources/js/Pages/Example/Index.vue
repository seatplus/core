<template>
  <div class="p-[37px]">
    <PageHeader>Example Plugin</PageHeader>
    <p>{{ greeting }}</p>
    <p>{{ trans_choice(':count fleet|:count fleets', 2) }}</p>
  </div>
</template>

<script setup>
import PageHeader from '@/Shared/Layout/PageHeader.vue';
import { useTranslations } from '@/composables/useTranslations';

const { trans_choice } = useTranslations();

defineProps({
    greeting: {
        type: String,
        required: true,
    },
});
</script>
