<template>
  <div class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
    <TextField
      id="search"
      v-model="search"
      type="search"
      :label="trans('Search')"
      autocomplete="off"
      class="md:col-span-2 lg:col-span-1"
    />

    <ComboboxMultiselect
      v-model="regions"
      :options="options.regions"
      :label="trans('Region')"
      :placeholder="trans('All regions')"
      input-id="region-filter"
    />

    <ComboboxMultiselect
      v-model="systems"
      :options="options.systems"
      :label="trans('Solar System')"
      :placeholder="trans('All systems')"
      input-id="system-filter"
    />

    <div class="flex items-center gap-3 self-start">
      <label
        for="compact-view"
        class="cursor-pointer text-sm font-medium leading-5 text-content-secondary"
      >
        {{ trans('Compact view') }}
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
import TextField from "@/Shared/Layout/Forms/TextField.vue";
import ComboboxMultiselect from "@/Shared/Components/ComboboxMultiselect.vue";
import SimpleToggle from "@/Shared/SimpleToggle.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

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
