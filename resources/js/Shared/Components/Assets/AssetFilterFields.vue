<template>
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
      :options="options.regions"
      label="Region"
      placeholder="All regions"
      input-id="region-filter"
    />

    <ComboboxMultiselect
      v-model="systems"
      :options="options.systems"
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
        v-model="compact"
      />
    </div>

    <slot />
  </div>
</template>

<script setup>
import ComboboxMultiselect from "@/Shared/Components/ComboboxMultiselect.vue";
import SimpleToggle from "@/Shared/SimpleToggle.vue";

defineProps({
    // Regions/systems present in the characters' locations.
    options: {
        type: Object,
        required: true,
    },
});

const search = defineModel('search', { type: String, default: '' })
const regions = defineModel('regions', { type: Array, required: true })
const systems = defineModel('systems', { type: Array, required: true })
const compact = defineModel('compact', { type: Boolean, required: true })
</script>
