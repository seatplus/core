<template>
  <div class="space-y-3">
    <PageHeader :page-title="trans('Observation')" />

    <p class="max-w-4xl text-sm leading-5 text-content-muted">
      {{ trans('Employees of the corporations you manage: their SSO-scope compliance, last in-game activity, and lifecycle status.') }}
    </p>

    <EmptyState
      v-if="corporations.length === 0"
      :icon="EyeIcon"
      :title="trans('Nothing to observe')"
      :description="trans('No corporation or alliance SSO scopes are configured for the corporations you manage.')"
    />

    <ObservationComponent
      v-for="corporation in corporations"
      :key="corporation.corporation_id"
      :corporation="corporation"
    />
  </div>
</template>

<script setup>
import { EyeIcon } from "@heroicons/vue/24/outline";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import ObservationComponent from "./ObservationComponent.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

defineProps({
  corporations: {
    required: true,
    type: Array,
  },
});
</script>
