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
            <LoadingSpinner class="mx-auto h-8 w-8 text-content-subtle" />
            <span class="mt-2 block text-sm font-medium text-content-muted">
              {{ trans('loading more locations…') }}
            </span>
          </div>
        </template>
      </InfiniteScroll>

      <EmptyState
        v-if="! locations.length && ! loading"
        :title="trans('No assets found')"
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
        <LoadingSpinner class="h-5 w-5 text-content-subtle" />
        <span class="text-sm font-medium text-content-muted">{{ trans('updating…') }}</span>
      </div>
    </div>
  </div>
</template>

<script setup>
import LoadingSpinner from "@/Shared/Layout/LoadingSpinner.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import { computed, watch } from "vue";
import { InfiniteScroll, usePage } from "@inertiajs/vue3";
import LocationComponent from "./LocationComponent.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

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
