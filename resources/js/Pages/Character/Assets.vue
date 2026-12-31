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

    <div>
      <div class="mb-6 rounded-lg bg-surface-raised px-4 py-5 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
        <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
          <div class="md:col-span-2 lg:col-span-1">
            <label
              for="search"
              class="block text-sm font-medium leading-5 text-content-secondary"
            >
              Search
            </label>
            <input
              id="search"
              v-model="search"
              type="search"
              autocomplete="off"
              class="mt-1 block w-full rounded-md border-line-strong shadow-xs focus:border-focus focus:ring-focus sm:text-sm"
            >
          </div>

          <ComboboxMultiselect
            v-model="regions"
            :options="filterOptions.regions"
            label="Region"
            placeholder="All regions"
            input-id="region-filter"
          />

          <ComboboxMultiselect
            v-model="systems"
            :options="filterOptions.systems"
            label="Solar System"
            placeholder="All systems"
            input-id="system-filter"
          />

          <div class="flex items-center gap-3 self-start">
            <label
              for="compact-view"
              class="cursor-pointer text-sm font-medium leading-5 text-content-secondary"
            >
              Compact view
            </label>
            <SimpleToggle
              id="compact-view"
              v-model="switchValue"
            />
          </div>

          <SelectedEntity class="lg:col-span-2" />
        </div>
      </div>

      <AssetsComponent
        :compact="switchValue"
        :loading="searching"
        :filter="appliedFilter"
      />
    </div>
  </div>
</template>

<script setup>
import {computed, ref, watch} from 'vue'
import { router } from "@inertiajs/vue3";
import PageHeader from "@/Shared/Layout/PageHeader.vue"
import EntitySelectionButton from "@/Shared/Components/SlideOver/EntitySelectionButton.vue";
import AssetsComponent from "@/Shared/Components/Assets/AssetsComponent.vue";
import DispatchUpdateButton from "@/Shared/Components/SlideOver/DispatchUpdateButton.vue";
import RequiredScopesWarning from "@/Shared/SidebarLayout/RequiredScopesWarning.vue";
import SimpleToggle from "@/Shared/SimpleToggle.vue";
import SelectedEntity from "@/Shared/Components/SelectedEntity.vue";
import ComboboxMultiselect from "@/Shared/Components/ComboboxMultiselect.vue";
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
const search = ref(new URLSearchParams(window.location.search).get('search'))
// True while a filter reload is in flight, so the list can show it's updating.
const searching = ref(false)
const regions = ref([])
const systems = ref([])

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

// Reload only the `assets` scroll prop with the current filters; reset so
// <InfiniteScroll> replaces the list with the filtered first page instead of merging.
const reload = () => {
    appliedFilter.value = cleanParams.value

    router.reload({
        only: ['assets'],
        reset: ['assets'],
        data: cleanParams.value,
        preserveState: true,
        preserveScroll: true,
        // Filters are sent to the server but kept out of the browser URL (stays /character/assets).
        preserveUrl: true,
        onStart: () => { searching.value = true },
        onFinish: () => { searching.value = false },
    })
}

const debouncedReload = _.debounce(reload, 500)

// Search reloads on 3+ chars or when cleared; region/system selections reload immediately.
watch(search, (newValue) => {
    if (! newValue || _.size(newValue) >= 3) {
        debouncedReload()
    }
})

watch([regions, systems], () => reload(), { deep: true })

watch(switchValue, (value) => ls.set(COMPACT_VIEW_KEY, value, COMPACT_VIEW_TTL))

const pageTitle = 'Character Assets'
</script>
