<template>
  <!-- Two lines per asset on small screens, the columns of CompactAssetListComponent on large ones. -->
  <li
    :class="[even ? 'bg-surface-muted' : 'bg-surface-raised', {'hover:bg-surface-strong/60': hasContent}]"
    class="relative grid grid-flow-col grid-cols-[minmax(0,1fr)_auto_1.25rem] grid-rows-[auto_auto] items-center gap-x-4 px-4 py-2 text-sm text-content-muted transition-colors duration-150 ease-in-out sm:px-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)_7rem_7rem_1.25rem] lg:grid-rows-1 lg:py-1"
  >
    <div class="flex min-w-0 items-center gap-3">
      <div class="flex shrink-0 -space-x-1">
        <EveImage
          :object="type"
          :size="256"
          tailwind_class="h-5 w-5 rounded-full"
        />
        <EveImage
          v-if="hasOwnerPicture"
          tailwind_class="h-5 w-5 rounded-full"
          :object="{character_id: entry.owner_id, name: 'N/A'}"
          :size="128"
        />
      </div>
      <span
        class="min-w-0 font-medium leading-6 wrap-break-word"
        :class="hasContent ? 'text-accent' : 'text-content'"
      >{{ type.name }}</span>
    </div>

    <div class="min-w-0 wrap-break-word">
      {{ group }}
    </div>

    <div class="whitespace-nowrap text-right tabular-nums text-content">
      <span class="lg:hidden">×</span>{{ entry.quantity.toLocaleString() }}
    </div>

    <div class="whitespace-nowrap text-right tabular-nums">
      <span v-if="entry.volume">{{ getMetricPrefix(entry.volume) }}</span>
    </div>

    <div class="row-span-2 lg:row-span-1">
      <ChevronRightIcon
        v-if="hasContent"
        class="h-5 w-5 text-content-subtle"
        aria-hidden="true"
      />
    </div>

    <AssetContentsLink
      v-if="hasContent"
      :character-id="entry.owner_id"
      :item-id="entry.item_id"
      :name="type.name"
    />
  </li>
</template>

<script setup>
import {prefix} from "metric-prefix";
import { ChevronRightIcon } from '@heroicons/vue/20/solid'
import EveImage from "@/Shared/EveImage.vue"
import {computed, defineAsyncComponent} from "vue";
import {usePage} from "@inertiajs/vue3";

// Async to break the import cycle between ItemList and AssetContentsLink.
const AssetContentsLink = defineAsyncComponent(() => import("./AssetContentsLink.vue"));

const props = defineProps({
    entry: {
        required: true,
        type: Object
    },
    even: {
        required: true,
        type: Number
    }
})

const type_name = _.get(props.entry, 'type.name', 'missing type information')
const name = props.entry.name ? `${props.entry.name} (${type_name})` : type_name
const type = {
    ...props.entry.type,
    name: name
}


const group = computed(() => {
    let group_name =  _.get(props.entry, 'type.group.name', 'missing group information')

    return props.entry.is_singleton ? group_name : `${group_name} (packaged)`
})

const hasContent = computed(() => {
    // Unfiltered list sends content_count; the filtered path sends the loaded content array.
    return (props.entry.content_count ?? _.size(props.entry.content)) > 0
})

// Show the owner avatar when the user has more than one character.
const hasOwnerPicture = computed(() => usePage().props.user.data.characters.length > 1)

// Methods
const getMetricPrefix = function (numeric_value) {
    // metric-prefix throws on null and NaN, which would crash the whole render.
    if (numeric_value === null || numeric_value === undefined || isNaN(numeric_value)) {
        return ''
    }

    return prefix(numeric_value, {precision: 3, unit: 'm³'})
}
</script>
