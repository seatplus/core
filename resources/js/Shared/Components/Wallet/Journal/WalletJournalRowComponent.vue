<template>
  <Disclosure
    as="li"
    :class="even ? 'bg-surface-muted' : 'bg-surface-raised'"
    class="grid grid-cols-1 @xs:grid-cols-2 @min-[34rem]:grid-cols-[6.5rem_minmax(0,1fr)_11rem_2.75rem] text-sm text-content-secondary focus-within:ring-2 focus-within:ring-inset focus-within:ring-focus"
  >
    <div class="px-6 @min-[34rem]:px-3 py-4 @min-[34rem]:py-1 self-center @min-[34rem]:row-span-2">
      <span class="block text-sm text-content-muted @min-[34rem]:hidden">
        {{ trans('Date') }}
      </span>
      <Time :timestamp="entry.date" />
    </div>
    <div class="px-6 @xs:pl-0 @xs:pr-3 @min-[34rem]:px-3 py-4 @min-[34rem]:py-1 self-center wrap-break-word @min-[34rem]:row-span-2">
      <span class="block text-sm text-content-muted @min-[34rem]:hidden">
        {{ trans('Type') }}
      </span>
      {{ typeName(entry.ref_type) }}
    </div>
    <div class="pr-3 py-4 @min-[34rem]:pt-1 @min-[34rem]:pb-0 @min-[34rem]:col-start-3 whitespace-nowrap text-right font-medium tabular-nums text-content">
      <span class="block text-sm text-content-muted @min-[34rem]:hidden">
        {{ trans('Amount') }}
      </span>
      {{ entry.amount ? formatNumber(entry.amount) : '' }}
    </div>
    <div class="pr-3 py-4 @min-[34rem]:pt-0 @min-[34rem]:pb-1 @min-[34rem]:col-start-3 @min-[34rem]:row-start-2 whitespace-nowrap text-right font-medium @min-[34rem]:font-normal tabular-nums text-content @min-[34rem]:text-content-muted">
      <span class="block text-sm text-content-muted @min-[34rem]:hidden">
        {{ trans('Balance') }}
      </span>
      {{ entry.balance ? formatNumber(entry.balance) : '' }}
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
      <ExtendedWalletJournalRowComponent :entry="entry" />
    </DisclosurePanel>
  </Disclosure>
</template>

<script setup>
import { Disclosure, DisclosureButton, DisclosurePanel } from "@headlessui/vue";
import { ChevronDownIcon } from "@heroicons/vue/20/solid";
import IconButton from "@/Shared/Layout/IconButton.vue";
import Time from "@/Shared/Time.vue";
import ExtendedWalletJournalRowComponent from "./ExtendedWalletJournalRowComponent.vue";
import { useTranslations } from "@/composables/useTranslations";
import { useWalletJournalTypes } from "@/composables/useWalletJournalTypes";
import { useLocaleFormat } from "@/composables/useLocaleFormat";

const { formatNumber } = useLocaleFormat()
const { trans } = useTranslations()
const { typeName } = useWalletJournalTypes()

defineProps({
    entry: {
        required: true,
        type: Object
    },
    even: {
        required: true,
        type: Number
    }
});

</script>
