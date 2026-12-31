<template>
  <div class="space-y-8">
    <div class="grid gap-6 sm:grid-cols-2 sm:gap-x-12">
      <ContractTypeComponent :contract="contract" />
      <DetailsComponent :contract="contract" />
      <div>
        <h4 class="mb-1 text-sm text-content-muted">
          {{ trans('Issuer') }}
        </h4>
        <IssuerComponent :contract="contract" />
      </div>
      <div>
        <h4 class="mb-1 text-sm text-content-muted">
          {{ trans('Assignee') }}
        </h4>
        <AssigneeComponent :contract="contract" />
      </div>
    </div>
    <section
      v-for="section in sections"
      :key="section.title"
    >
      <SectionHeading
        :level="4"
        size="medium"
      >
        {{ section.title }}
      </SectionHeading>
      <ul class="mt-2 max-h-96 overflow-y-auto border-y border-line divide-y divide-line">
        <li
          v-for="item in section.items"
          :key="item.record_id"
          class="flex items-center gap-4 py-3 text-sm"
        >
          <EveImage
            v-if="item.type"
            class="shrink-0"
            tailwind_class="h-10 w-10 rounded-full bg-surface-muted"
            :object="item.type"
            :size="128"
            :bpo="item.raw_quantity === -1"
          />
          <div class="min-w-0 flex-1 wrap-anywhere">
            <p class="font-medium text-content">
              {{ item.type?.name ?? trans('Unknown') }}
            </p>
            <p class="text-content-muted">
              {{ itemDescription(item) }}
            </p>
          </div>
          <div class="shrink-0 text-right tabular-nums">
            <p class="font-medium text-content">
              <span class="sr-only">{{ trans('Quantity') }}</span>
              {{ formatNumber(item.quantity) }}
            </p>
            <p
              v-if="item.type"
              class="text-content-muted"
            >
              {{ formatVolume(item.quantity * item.type.volume) }}
            </p>
          </div>
        </li>
      </ul>
    </section>
  </div>
</template>

<script>
import {useValidateObject} from "@/Functions/useValidateObject";

const schema = {
    items: value => _.isArray(value),
}

schema.items.required = true
</script>

<script setup>
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import { computed } from "vue";
import EveImage from "@/Shared/EveImage.vue"
import AssigneeComponent from "./Cells/AssigneeComponent.vue";
import IssuerComponent from "./Cells/IssuerComponent.vue";
import ContractTypeComponent from "./Cells/ContractTypeComponent.vue";
import DetailsComponent from "./Cells/DetailsComponent.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useTranslations } from "@/composables/useTranslations";

const { formatNumber, formatVolume } = useLocaleFormat()
const { trans } = useTranslations()

const props = defineProps({
    contract: {
        required: true,
        type: Object,
        validator: value => useValidateObject(value, schema)
    }
});

const sections = computed(() => [
    { title: trans('Requested Items'), items: _.reject(props.contract.items, 'is_included') },
    { title: trans('Included Items'), items: _.filter(props.contract.items, 'is_included') },
].filter(({ items }) => items.length > 0))

function isBlueprint(item) {
    return _.get(item, 'type.category.name') === 'Blueprint'
}

function itemState(item) {
    if (isBlueprint(item)) {
        return item.raw_quantity === -1 ? trans('Blueprint original') : trans('Blueprint copy')
    }

    return item.is_singleton ? null : trans('Packaged')
}

function itemDescription(item) {
    return _.compact([item.type?.group?.name, itemState(item)]).join(' · ')
}
</script>
