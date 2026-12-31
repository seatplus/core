<template>
  <WideListElement
    v-for="asset in items"
    :key="asset.item_id"
  >
    <template #avatar>
      <span class="inline-flex w-12 shrink-0 flex-col items-end">
        <EveImage
          v-if="asset.type"
          tailwind_class="h-12 w-12 rounded-full bg-surface-muted"
          :object="asset.type"
          :size="128"
        />
        <span
          v-else
          class="inline-flex h-12 w-12 items-center justify-center rounded-full bg-surface-strong text-sm font-medium text-content-secondary"
        >N/A</span>

        <span
          v-if="asset.quantity > 1 && fitsOnImage(asset.quantity)"
          class="relative -mt-4 -mb-1 -mr-1 rounded-full bg-accent-soft px-2 py-0.5 text-xs font-medium leading-4 tabular-nums text-accent-soft-content"
        >{{ formatNumber(asset.quantity) }}</span>
      </span>
      <EveImage
        v-if="hasOwnerPicture"
        tailwind_class="ml-1 h-12 w-12 rounded-full bg-surface-muted"
        :object="ownerObject(asset)"
        :size="128"
      />
    </template>

    <template #upper_left>
      <span :class="{ 'text-accent': hasContent(asset) }">{{ getName(asset) }}</span>
    </template>

    <template #lower_left>
      <template v-if="asset.name">
        <TagIcon
          class="shrink-0 mr-1.5 h-5 w-5 text-content-subtle"
          aria-hidden="true"
        />
        <span class="truncate">{{ getType(asset).name }}</span>
      </template>
      <Badge
        v-if="! fitsOnImage(asset.quantity)"
        variant="accent"
        class="shrink-0 tabular-nums"
        :class="{ 'ml-2': asset.name }"
      >
        {{ formatNumber(asset.quantity) }}
      </Badge>
    </template>

    <template #upper_right>
      <div class="flex justify-between gap-4">
        <span>
          {{ getType(asset).group.name }} <span
            v-if="!asset.is_singleton"
            class="text-content-muted"
          >{{ trans('(packaged)') }}</span>
        </span>
        <span
          v-if="asset.volume"
          class="shrink-0 whitespace-nowrap text-right tabular-nums"
        >{{ formatVolume(asset.volume) }}</span>
      </div>
    </template>

    <template #navigation>
      <!-- Stays in the layout without contents, so that the columns of all rows align. -->
      <ChevronRightIcon
        class="h-5 w-5 text-content-subtle"
        :class="{ invisible: ! hasContent(asset) }"
        aria-hidden="true"
      />
      <AssetContentsLink
        v-if="hasContent(asset)"
        :character-id="asset.owner_id"
        :item-id="asset.item_id"
        :name="getName(asset)"
      />
    </template>
  </WideListElement>
</template>

<script setup>

import WideListElement from "@/Shared/WideListElement.vue";
import EveImage from "@/Shared/EveImage.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import { usePage } from '@inertiajs/vue3';
import {computed, defineAsyncComponent} from "vue";

// Async to break the import cycle between ItemList and AssetContentsLink.
const AssetContentsLink = defineAsyncComponent(() => import("./AssetContentsLink.vue"));
import {TagIcon, ChevronRightIcon} from "@heroicons/vue/20/solid";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useTranslations } from "@/composables/useTranslations";

const { formatNumber, formatVolume } = useLocaleFormat()
const { trans } = useTranslations()

defineProps({
  items: {
    type: Array,
    required: true,
  },
});

// Show the owner avatar when the user has more than one character (helps attribute assets).
const hasOwnerPicture = computed(() => usePage().props.user.data.characters.length > 1)

// content_count on the (unfiltered) list path; the loaded content array on the filtered path.
const hasContent = function (asset) {
    return (asset.content_count ?? _.size(asset.content)) > 0
}

// A wider badge would reach beyond the row or cover the name.
const fitsOnImage = (quantity) => quantity < 1_000_000

const getType = function (asset) {

  let type = asset.type

  // if type is not set we create a dummy type
  if (!type) {
    type = {
      name: trans('Unknown'),
      group: {
        name: trans('Unknown')
      }
    }
  }

  return type
}

// Most assets have no name of their own.
const getName = (asset) => asset.name ?? getType(asset).name

const ownerObject = function (asset) {

  return {
      character_id: asset.owner_id,
      name: 'n/a'
  }
}

</script>
