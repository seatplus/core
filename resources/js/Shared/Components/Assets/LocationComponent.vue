<template>
  <Card
    ref="card"
    :padded="false"
  >
    <div
      class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 border-b border-line px-4 sm:px-6"
      :class="compact ? 'py-2' : 'py-3'"
    >
      <div class="flex min-w-0 flex-wrap items-baseline gap-x-3">
        <SectionHeading
          :level="3"
          size="medium"
        >
          <LocationName :location="location" />
        </SectionHeading>
        <p
          v-if="hasLoaded"
          class="text-sm tabular-nums text-content-muted"
        >
          {{ trans_choice(':count item|:count items', total, { count: formatNumber(total) }) }}
        </p>
        <span
          v-else
          class="inline-block h-3 w-16 rounded bg-surface-strong animate-pulse"
        />
      </div>
      <Button
        v-if="location.is_manual_location && context !== 'recruitment'"
        button-size="small"
        @click="openModal = true"
      >
        {{ trans('Add location information') }}
      </Button>
    </div>

    <div
      v-if="!hasLoaded"
      class="divide-y divide-line"
    >
      <div
        v-for="n in 3"
        :key="n"
        class="flex items-center gap-4 px-4 py-4 sm:px-6"
      >
        <div class="h-10 w-10 rounded-full bg-surface-strong animate-pulse" />
        <div class="flex-1 space-y-2">
          <div class="h-3 w-1/3 rounded bg-surface-strong animate-pulse" />
          <div class="h-3 w-1/4 rounded bg-surface-strong animate-pulse" />
        </div>
      </div>
    </div>

    <ItemList
      v-else
      :items="items"
      :compact="compact"
    />

    <!-- Reaching this loads the next page of the location's items. -->
    <div ref="sentinel" />
    <div
      v-if="hasLoaded && http.processing"
      class="py-4 text-center text-sm font-medium text-content-muted"
      role="status"
    >
      {{ trans('loading more…') }}
    </div>

    <AddManualLocationModal
      v-model="openModal"
      :location_id="location.location_id"
    />
  </Card>
</template>

<script setup>
import Card from "@/Shared/Layout/Cards/Card.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import Button from "@/Shared/Layout/Button.vue";
import ItemList from "./ItemList.vue";
import AddManualLocationModal from "./AddManualLocationModal.vue";
import LocationName from "./LocationName.vue";
import { computed, onBeforeUnmount, onMounted, ref, watch } from "vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useHttp } from "@inertiajs/vue3";
import { location as locationAction } from "@/actions/Seatplus/Web/Http/Controllers/Character/AssetsController";
import { useTranslations } from "@/composables/useTranslations";

const { formatNumber } = useLocaleFormat();
const { trans, trans_choice } = useTranslations();

const props = defineProps({
    location: {
        required: true,
        type: Object,
    },
    context: {
        required: false,
        type: String,
        default: "character",
    },
    compact: {
        required: false,
        default: false,
        type: Boolean,
    },
    // The applied asset filter (search/systems/regions/types/groups/categories + character_ids),
    // forwarded to the per-location endpoint so a location shows only its matching top-level items.
    filter: {
        required: false,
        type: Object,
        default: () => ({}),
    },
    locationUrl: {
        required: false,
        type: Function,
        default: (location_id, options) => locationAction.url({ location_id }, options),
    },
});

const http = useHttp({});
const openModal = ref(false);
const items = ref([]);
const total = ref(0);
const currentPage = ref(0);
const lastPage = ref(1);
const isVisible = ref(false);
const card = ref(null);
const sentinel = ref(null);

const hasLoaded = computed(() => currentPage.value > 0);
const canLoadMore = computed(() => currentPage.value > 0 && currentPage.value < lastPage.value);

let runningFetch = null;

const fetchPage = async (page) => {
    if (runningFetch) {
        return;
    }

    const currentFetch = {};
    runningFetch = currentFetch;

    const url = props.locationUrl(props.location.location_id, { query: { ...props.filter, items: page } });

    try {
        const response = await http.get(url);

        // The filter has changed since, and its own request brings the items.
        if (runningFetch !== currentFetch) {
            return;
        }

        const data = response?.data ?? [];
        const meta = response?.meta ?? {};

        items.value = page === 1 ? data : [...items.value, ...data];
        currentPage.value = meta.current_page ?? page;
        lastPage.value = meta.last_page ?? page;
        total.value = meta.total ?? items.value.length;
    } finally {
        if (runningFetch === currentFetch) {
            runningFetch = null;
        }
    }
};

const loadFirstPage = () => {
    if (! hasLoaded.value) {
        fetchPage(1);
    }
};

const loadNextPage = () => {
    if (canLoadMore.value) {
        fetchPage(currentPage.value + 1);
    }
};

let observer;
onMounted(() => {
    // 300px rootMargin so a location (and its next page) start loading just before entering view.
    observer = new IntersectionObserver(
        (entries) => entries.forEach((entry) => {
            if (entry.target === card.value.$el) {
                isVisible.value = entry.isIntersecting;
                if (entry.isIntersecting) {
                    loadFirstPage();
                }
            }
            if (entry.target === sentinel.value && entry.isIntersecting) {
                loadNextPage();
            }
        }),
        { rootMargin: "300px" },
    );
    observer.observe(card.value.$el);
    if (sentinel.value) {
        observer.observe(sentinel.value);
    }
});
onBeforeUnmount(() => observer?.disconnect());

// A filter change re-queries the shell list; reset this location and reload it if it's on screen
// (off-screen locations reset and lazy-load again when scrolled to).
watch(() => props.filter, () => {
    runningFetch = null;
    currentPage.value = 0;
    lastPage.value = 1;
    total.value = 0;
    items.value = [];
    if (isVisible.value) {
        loadFirstPage();
    }
}, { deep: true });
</script>
