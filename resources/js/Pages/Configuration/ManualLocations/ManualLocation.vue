<template>
  <div class="space-y-6">
    <PageHeader :page-title="trans('Manual Locations')" />

    <Deferred data="data">
      <template #fallback>
        <div class="animate-pulse space-y-10">
          <div class="h-24 rounded-lg bg-surface-strong" />
          <div class="h-24 rounded-lg bg-surface-strong" />
        </div>
      </template>

      <div
        v-if="locations.length > 0"
        class="space-y-10"
      >
        <ManualLocationComponent
          v-for="location in locations"
          :key="location.location_id"
          :location="location"
          @on-submitted-suggestion="refresh"
        />
      </div>
      <Card
        v-else
        :padded="false"
      >
        <EmptyState :title="trans('No suggestions to review.')" />
      </Card>
    </Deferred>
  </div>
</template>

<script setup>
import { computed } from "vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import ManualLocationComponent from "./ManualLocationComponent.vue";
import { Deferred, router } from "@inertiajs/vue3";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
  // Deferred prop: the full ManualLocation suggestion list, resolved server-side.
  data: {
    type: Array,
    default: () => [],
  },
})

// After a suggestion is accepted, re-resolve just the deferred list.
const refresh = () => router.reload({ only: ['data'] })

// Competing suggestions per location; locations that still need a choice come first.
const locations = computed(() => _.chain(props.data)
  .groupBy('location_id')
  .map((suggestions, locationId) => ({
    location_id: _.toInteger(locationId),
    data: suggestions,
    selected: _.find(suggestions, 'selected'),
  }))
  .sortBy((location) => Boolean(location.selected))
  .value())
</script>
