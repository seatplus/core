<template>
  <CardWithHeader v-if="isShown">
    <template #header>
      <SectionHeading :level="3">
        {{ name }}
      </SectionHeading>
    </template>
    <ul class="divide-y divide-line">
      <WideListElement
        v-for="asset in filtered_items"
        :key="asset.item_id"
        :url="url(asset)"
      >
        <template #avatar>
          <span class="inline-flex flex-col items-end">
            <EveImage
              tailwind_class="h-12 w-12 rounded-full bg-surface-muted"
              :object="asset.type"
              :size="128"
            />
            <span
              v-if="asset.quantity > 1"
              class="relative -mt-4 -mb-1 -mr-1 rounded-full bg-accent-soft px-2 py-0.5 text-xs font-medium leading-4 tabular-nums text-accent-soft-content"
            >{{ formatNumber(asset.quantity) }}</span>
          </span>
        </template>

        <template #upper_left>
          {{ asset.name ?? asset.type.name }}
        </template>

        <template #lower_left>
          <template v-if="asset.name">
            <TagIcon
              class="shrink-0 mr-1.5 h-5 w-5 text-content-subtle"
              aria-hidden="true"
            />
            <span class="truncate">{{ asset.type.name }}</span>
          </template>
        </template>

        <template #upper_right>
          {{ asset.type.group.name }} <span
            v-if="!asset.is_singleton"
            class="text-content-muted"
          >{{ trans('(packaged)') }}</span>
        </template>

        <template #lower_right>
          <ScaleIcon
            class="shrink-0 mr-1.5 h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
          <span class="tabular-nums">{{ formatVolume(asset.quantity * asset.type.volume) }}</span>
        </template>

        <template #navigation>
          <ChevronRightIcon
            v-if="hasContent(asset.content)"
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </template>
      </WideListElement>
    </ul>
  </CardWithHeader>
</template>

<script setup>
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import { computed } from "vue";
import { ChevronRightIcon, ScaleIcon, TagIcon } from "@heroicons/vue/20/solid";
import WideListElement from "../WideListElement.vue";
import EveImage from "../EveImage.vue"
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { item as itemRoute } from "@/actions/Seatplus/Web/Http/Controllers/Character/AssetsController";
import { useTranslations } from "@/composables/useTranslations";

const { formatNumber, formatVolume } = useLocaleFormat()
const { trans } = useTranslations()

const props = defineProps({
    name: {
        type: String,
        required: true
    },
    items: {
        type: Array,
        required: true
    },
    slots: {
        type: Array,
        required: true
    }
});

const filtered_items = computed(() => _.sortBy(_.each(_.filter(props.items, (item) => props.slots.includes(item.location_flag)), (item) => item.index = props.slots.indexOf(item.location_flag)), 'index'))

const isShown = computed(() => !_.isEmpty(filtered_items.value))

function url(asset) {
    return _.isEmpty(asset.content) ? '' : itemRoute.url({character_id: asset.owner_id, item_id: asset.item_id})
}

function hasContent(content) {
    return !_.isEmpty(content)
}
</script>
