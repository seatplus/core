<template>
  <Disclosure
    as="li"
    :class="even ? 'bg-surface-muted' : 'bg-surface-raised'"
    class="grid grid-cols-1 @xs:grid-cols-2 @min-[34rem]:grid-cols-[6.5rem_minmax(0,1fr)_11rem_2.75rem] text-sm text-content-secondary focus-within:ring-2 focus-within:ring-inset focus-within:ring-focus"
  >
    <div class="px-6 @min-[34rem]:px-3 py-4 @min-[34rem]:pt-1 @min-[34rem]:pb-0 self-end">
      <span class="block text-sm text-content-muted @min-[34rem]:hidden">
        {{ trans('Date') }}
      </span>
      <Time :timestamp="entry.date" />
    </div>
    <div class="px-6 @xs:pl-0 @xs:pr-3 @min-[34rem]:px-3 py-4 @min-[34rem]:pt-0 @min-[34rem]:pb-1 self-end @min-[34rem]:self-start @min-[34rem]:col-start-1 @min-[34rem]:row-start-2">
      <span class="sr-only">{{ trans('Bought or Sold') }}</span>
      {{ entry.is_buy ? trans('Bought') : trans('Sold') }}
    </div>
    <div class="px-6 @min-[34rem]:px-3 py-4 @min-[34rem]:py-1 self-center col-span-full @min-[34rem]:col-span-1 @min-[34rem]:col-start-2 @min-[34rem]:row-start-1 @min-[34rem]:row-span-2">
      <span class="block text-sm text-content-muted @min-[34rem]:hidden">
        {{ trans('Type') }}
      </span>
      <div
        v-if="entry.type"
        class="flex items-center"
      >
        <div class="shrink-0">
          <EveImage
            :object="entry.type"
            :size="256"
            tailwind_class="h-12 w-12 rounded-full"
          />
        </div>
        <div class="ml-4 min-w-0">
          <h3 class="leading-6 font-medium text-content wrap-break-word">
            {{ entry.type.name }}
          </h3>
          <p
            v-if="entry.type.group || entry.type.category"
            class="text-sm text-content-muted truncate"
          >
            {{ getTypeDescription }}
          </p>
        </div>
      </div>
    </div>
    <div class="pr-3 py-4 @min-[34rem]:py-1 self-center @xs:col-start-2 @min-[34rem]:col-start-3 @min-[34rem]:row-start-1 @min-[34rem]:row-span-2 whitespace-nowrap text-right font-medium tabular-nums text-content">
      <span class="block text-sm text-content-muted @min-[34rem]:hidden">
        {{ trans('Total') }}
      </span>
      {{ formatNumber(entry.quantity * entry.unit_price) }}
    </div>
    <div class="px-6 @min-[34rem]:px-2 py-4 @min-[34rem]:py-1 self-center text-right col-span-full @min-[34rem]:col-span-1 @min-[34rem]:col-start-4 @min-[34rem]:row-start-1 @min-[34rem]:row-span-2">
      <DisclosureButton
        :as="IconButton"
        :icon="ChevronDownIcon"
        :label="trans('Expand')"
        class="[&>svg]:transition-transform aria-expanded:[&>svg]:rotate-180"
      />
    </div>
    <DisclosurePanel class="col-span-full px-6 @min-[34rem]:px-3 py-4 @min-[34rem]:py-1">
      <ExtendedWalletTransactionRowComponent :entry="entry" />
    </DisclosurePanel>
  </Disclosure>
</template>

<script setup>
import { Disclosure, DisclosureButton, DisclosurePanel } from "@headlessui/vue";
import { ChevronDownIcon } from "@heroicons/vue/20/solid";
import IconButton from "@/Shared/Layout/IconButton.vue";
import { computed } from "vue";
import EveImage from "@/Shared/EveImage.vue"
import Time from "@/Shared/Time.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import ExtendedWalletTransactionRowComponent from "./ExtendedWalletTransactionRowComponent.vue";
import { useTranslations } from "@/composables/useTranslations";

const { formatNumber } = useLocaleFormat()
const { trans } = useTranslations()

const props = defineProps({
    entry: {
        required: true,
        type: Object
    },
    even: {
        required: true,
        type: Number
    }
});

const getTypeDescription = computed(() => {
    let group_name = _.get(props.entry.type, 'group.name')
    let category_name = _.get(props.entry.type, 'entry.type.category.name')

    if (_.isUndefined(group_name))
        return ''

    if(_.isUndefined(category_name))
        return group_name

    return group_name + ' | ' + category_name
})
</script>
