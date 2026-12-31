<template>
  <Disclosure
    as="li"
    :class="even ? 'bg-surface-muted' : 'bg-surface-raised'"
    class="grid grid-cols-2 sm:grid-cols-12 sm:gap-x-0 sm:gap-y-1 grid-flow-row text-sm text-content-secondary focus-within:ring-2 focus-within:ring-inset focus-within:ring-focus"
  >
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center whitespace-normal sm:col-span-2">
      <span class="block text-sm text-content-muted sm:hidden">
        Date
      </span>
      <Time :timestamp="entry.date" />
    </div>
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center whitespace-normal sm:col-span-2 truncate">
      <span class="block text-sm text-content-muted sm:hidden">
        Type
      </span>
      {{ getTranslation(entry) }}
    </div>
    <div class="px-3 py-4 sm:py-1 self-center wrap-anywhere sm:col-span-3 text-right font-medium tabular-nums text-content">
      <span class="block text-sm text-content-muted sm:hidden">
        Amount
      </span>
      {{ entry.amount ? formatNumber(entry.amount) : '' }}
    </div>
    <div class="px-3 py-4 sm:py-1 self-center wrap-anywhere sm:col-span-3 text-right font-medium tabular-nums text-content">
      <span class="block text-sm text-content-muted sm:hidden">
        Balance
      </span>
      {{ entry.balance ? formatNumber(entry.balance) : '' }}
    </div>
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center text-right sm:col-span-2 col-span-2">
      <DisclosureButton
        :as="IconButton"
        :icon="ChevronDownIcon"
        label="Expand"
        class="[&>svg]:transition-transform aria-expanded:[&>svg]:rotate-180"
      />
    </div>
    <DisclosurePanel class="col-span-2 sm:col-span-12 px-6 sm:px-3 py-4 sm:py-1">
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
import { useLocaleFormat } from "@/composables/useLocaleFormat";

const { formatNumber } = useLocaleFormat()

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

const { trans } = useTranslations();

function getTranslation(entry) {
    let string = 'web::wallet_journal.' + _.toString(entry.ref_type)

    return trans(string)
}
</script>
