<template>
  <div class="space-y-3">
    <RequiredScopesWarning :dispatch-transfer-object="dispatchTransferObject" />

    <PageHeader :page-title="pageTitle">
      <template #primary>
        <DispatchUpdateButton />
      </template>
      <template #secondary>
        <EntitySelectionButton />
      </template>
    </PageHeader>

    <SelectedEntity v-if="! isWide" />

    <div ref="results">
      <div
        v-if="isWide"
        class="mb-6 rounded-lg bg-surface-raised px-4 py-5 shadow-sm dark:ring-1 dark:ring-line sm:p-6"
      >
        <AssetFilterFields
          v-model:search="search"
          v-model:regions="regions"
          v-model:systems="systems"
          v-model:compact="switchValue"
          :options="filterOptions"
        >
          <SelectedEntity class="lg:col-span-2" />
        </AssetFilterFields>
      </div>

      <!-- Above the asset links (z-10), which would show through and catch the taps. -->
      <div
        v-else
        class="sticky top-0 z-20 -mx-4 mb-1 bg-surface px-4 py-2"
      >
        <Button
          :is-inertia-button="false"
          class="w-full gap-2"
          data-test="asset-filters"
          :aria-label="activeFilterCount ? `Filters, ${activeFilterCount} active` : undefined"
          aria-haspopup="dialog"
          :aria-expanded="filtersOpen"
          @click="filtersOpen = true"
        >
          <FunnelIcon
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
          Filters
          <span
            v-if="activeFilterCount"
            class="min-w-5 rounded-full bg-accent-solid px-1.5 text-center text-xs leading-5 tabular-nums text-solid-content"
          >{{ activeFilterCount }}</span>
        </Button>
      </div>

      <AssetsComponent
        :compact="switchValue"
        :loading="searching"
        :filter="appliedFilter"
      />
    </div>

    <teleport
      v-if="! isWide"
      to="#destination"
    >
      <SlideOver v-model:open="filtersOpen">
        <template #title>
          Filters
        </template>
        <AssetFilterFields
          v-model:search="search"
          v-model:regions="regions"
          v-model:systems="systems"
          v-model:compact="switchValue"
          :options="filterOptions"
          class="px-6"
        />
        <div class="sticky -bottom-6 -mb-6 mt-auto grid grid-cols-[auto_1fr] gap-3 border-t border-line bg-surface-overlay px-6 pt-4 pb-6">
          <!-- Not disabled, because that would drop the focus after the click. -->
          <Button
            :is-inertia-button="false"
            :aria-disabled="! hasFilterInput"
            class="aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
            @click="clearFilters"
          >
            Clear all
          </Button>
          <Button
            variant="primary"
            :is-inertia-button="false"
            @click="filtersOpen = false"
          >
            Show results
          </Button>
        </div>
      </SlideOver>
    </teleport>
  </div>
</template>

<script setup>
import {computed, onBeforeUnmount, ref, watch} from 'vue'
import { router } from "@inertiajs/vue3";
import { useMediaQuery } from "@vueuse/core";
import { FunnelIcon } from "@heroicons/vue/20/solid";
import Button from "@/Shared/Layout/Button.vue";
import SlideOver from "@/Shared/Layout/SlideOver.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue"
import EntitySelectionButton from "@/Shared/Components/SlideOver/EntitySelectionButton.vue";
import AssetFilterFields from "@/Shared/Components/Assets/AssetFilterFields.vue";
import AssetsComponent from "@/Shared/Components/Assets/AssetsComponent.vue";
import DispatchUpdateButton from "@/Shared/Components/SlideOver/DispatchUpdateButton.vue";
import RequiredScopesWarning from "@/Shared/SidebarLayout/RequiredScopesWarning.vue";
import SelectedEntity from "@/Shared/Components/SelectedEntity.vue";
import { ls } from "@/Functions/useLocalStorage";

// Remember the compact/wide choice across visits (persisted for a year, refreshed on each toggle).
const COMPACT_VIEW_KEY = 'assets.compactView'
const COMPACT_VIEW_TTL = 365 * 24 * 60 * 60 * 1000

const props = defineProps({
    dispatchTransferObject: {
        type: Object,
        default: () => {}
    },
    characterIds: {
        type: Array,
        default: () => []
    },
    // Regions/systems present in the characters' locations — options for the filters.
    filterOptions: {
        required: false,
        type: Object,
        default: () => ({ regions: [], systems: [] })
    },
});

const switchValue = ref(ls.get(COMPACT_VIEW_KEY) ?? false)
// Hydrate the search box from the URL so a shared/reloaded ?search=… link shows its term.
const search = ref(new URLSearchParams(window.location.search).get('search') ?? '')
// True while a filter reload is in flight, so the list can show it's updating.
const searching = ref(false)
const regions = ref([])
const systems = ref([])
// Tailwind's `sm`; the fields exist once, so CSS alone cannot move them between the card and the panel.
const isWide = useMediaQuery('(min-width: 40rem)')
const filtersOpen = ref(false)
const results = ref(null)
let runningReload = null

const cleanParams = computed(() => {
    return {
        search: search.value === "" ? null : search.value,
        character_ids: props.characterIds,
        regions: _.map(regions.value, 'id'),
        systems: _.map(systems.value, 'id')
    }
})

// The filter actually applied to the list (updated when a reload fires). Per-location lazy
// loads bind to this — not the live search input — so they refetch in sync with the shell
// list rather than on every keystroke.
const appliedFilter = ref(cleanParams.value)

// The inputs can be ahead of the list, so this counts what the list is filtered by.
const activeFilterCount = computed(() => {
    const { search, regions, systems } = appliedFilter.value

    return (search ? 1 : 0) + regions.length + systems.length
})

const hasFilterInput = computed(() => search.value !== '' || regions.value.length > 0 || systems.value.length > 0)

function clearFilters() {
    if (! hasFilterInput.value) {
        return
    }

    search.value = ''
    regions.value = []
    systems.value = []
}

// The position in the old results means nothing in the new ones, and the end of the list would load its next page.
function scrollToResults() {
    const { top } = results.value.getBoundingClientRect()

    if (top < results.value.closest('main').getBoundingClientRect().top) {
        results.value.scrollIntoView({ block: 'start' })
    }
}

// Reload only the `assets` scroll prop with the current filters; reset so
// <InfiniteScroll> replaces the list with the filtered first page instead of merging.
const reload = () => {
    // This reload already sends the search term.
    debouncedReload.cancel()
    // An older answer could otherwise arrive last and replace the newer list.
    runningReload?.cancel()
    appliedFilter.value = cleanParams.value
    scrollToResults()

    let cancelToken = null

    router.reload({
        only: ['assets'],
        reset: ['assets'],
        data: cleanParams.value,
        preserveState: true,
        preserveScroll: true,
        // Filters are sent to the server but kept out of the browser URL (stays /character/assets).
        preserveUrl: true,
        onCancelToken: (token) => {
            cancelToken = token
            runningReload = token
        },
        onStart: () => { searching.value = true },
        onFinish: () => {
            if (runningReload === cancelToken) {
                runningReload = null
                searching.value = false
            }
        },
    })
}

const debouncedReload = _.debounce(reload, 500)

// It would otherwise reload whatever page the user went to.
onBeforeUnmount(() => debouncedReload.cancel())

// Search reloads on 3+ chars or when cleared; region/system selections reload immediately.
watch(search, (newValue) => {
    if (! newValue || _.size(newValue) >= 3) {
        debouncedReload()
    }
})

watch([regions, systems], () => reload(), { deep: true })

// Otherwise the panel would open by itself when the phone is turned back.
watch(isWide, () => { filtersOpen.value = false })

watch(switchValue, (value) => ls.set(COMPACT_VIEW_KEY, value, COMPACT_VIEW_TTL))

const pageTitle = 'Character Assets'
</script>
