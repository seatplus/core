<template>
  <div class="space-y-3">
    <PageHeader page-title="Observation" />

    <p class="max-w-4xl text-sm leading-5 text-content-muted">
      Employees of the corporations you manage: their SSO-scope compliance, last in-game activity,
      and lifecycle status.
    </p>

    <EmptyState
      v-if="corporations.length === 0"
      :icon="EyeIcon"
      title="Nothing to observe"
      description="No corporation or alliance SSO scopes are configured for the corporations you manage."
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

defineProps({
  corporations: {
    required: true,
    type: Array,
  },
});
</script>
