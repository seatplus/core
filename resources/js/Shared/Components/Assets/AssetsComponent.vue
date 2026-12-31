<template>
  <div class="relative">
    <DeferredContent :data="scrollKey">
      <InfiniteScroll
        :data="scrollKey"
        items-element="#assets-body"
        :buffer="750"
        :params="nextPageOptions"
        :manual="loading"
        preserve-url
      >
        <div
          id="assets-body"
          class="space-y-3 sm:space-y-4 transition-opacity duration-150"
          :class="{ 'opacity-40': loading }"
        >
          <LocationComponent
            v-for="location in locations"
            :key="location.location_id"
            :location="location"
            :context="context"
            :compact="compact"
            :filter="filter"
            :location-url="locationUrl"
          />
        </div>

        <template #loading>
          <div
            class="py-6 text-center"
            role="status"
          >
            <svg
              class="animate-spin mx-auto h-8 w-8 text-content-subtle"
              xmlns="http://www.w3.org/2000/svg"
              fill="none"
              aria-hidden="true"
              viewBox="0 0 24 24"
            >
              <circle
                class="opacity-25"
                cx="12"
                cy="12"
                r="10"
                stroke="currentColor"
                stroke-width="4"
              />
              <path
                class="opacity-75"
                fill="currentColor"
                d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
              />
            </svg>
            <span class="mt-2 block text-sm font-medium text-content-muted">
              loading more locations…
            </span>
          </div>
        </template>
      </InfiniteScroll>

      <EmptyState
        v-if="! locations.length && ! loading"
        title="No assets found"
      />
    </DeferredContent>

    <div
      v-if="loading"
      class="pointer-events-none absolute inset-x-0 top-0 flex justify-center pt-6"
    >
      <div
        class="inline-flex items-center gap-x-2 rounded-full bg-surface-overlay px-4 py-2 shadow-lg ring-1 ring-line"
        role="status"
      >
        <svg
          class="animate-spin h-5 w-5 text-content-subtle"
          xmlns="http://www.w3.org/2000/svg"
          fill="none"
          aria-hidden="true"
          viewBox="0 0 24 24"
        >
          <circle
            class="opacity-25"
            cx="12"
            cy="12"
            r="10"
            stroke="currentColor"
            stroke-width="4"
          />
          <path
            class="opacity-75"
            fill="currentColor"
            d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"
          />
        </svg>
        <span class="text-sm font-medium text-content-muted">updating…</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import { computed, watch } from "vue";
import { InfiniteScroll, usePage } from "@inertiajs/vue3";
import LocationComponent from "./LocationComponent.vue";

const props = defineProps({
    scrollKey: {
        required: false,
        type: String,
        default: 'assets'
    },
    context: {
        required: false,
        type: String,
        default: 'character'
    },
    compact: {
        required: false,
        default: false,
        type: Boolean
    },
    loading: {
        required: false,
        default: false,
        type: Boolean
    },
    // The applied asset filter, for the next page and each location's lazy per-location fetch.
    filter: {
        required: false,
        type: Object,
        default: () => ({})
    },
    locationUrl: {
        required: false,
        type: Function,
        default: undefined
    }
});

const page = usePage();

let runningNextPage = null

// The URL does not carry the filter, so the next page has to send it.
const nextPageOptions = computed(() => ({
    data: props.filter,
    onCancelToken: (token) => { runningNextPage = token },
    onFinish: () => { runningNextPage = null },
}))

// A page of the old filter would otherwise be added to the new results.
watch(() => props.filter, () => runningNextPage?.cancel())

const locations = computed(() => page.props[props.scrollKey]?.data ?? [])
</script>
