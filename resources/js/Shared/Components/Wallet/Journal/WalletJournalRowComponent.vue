<template>
  <li
    :class="even ? 'bg-surface-muted' : 'bg-surface-raised'"
    class="grid grid-cols-2 sm:grid-cols-12 sm:gap-x-0 sm:gap-y-1 grid-flow-row text-sm text-content-secondary focus-within:ring-2 focus-within:ring-inset focus-within:ring-focus"
  >
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center whitespace-normal sm:col-span-2">
      <label class="block text-sm text-content-muted sm:hidden">
        Date
      </label>
      <Time :timestamp="entry.date" />
    </div>
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center whitespace-normal sm:col-span-2 truncate">
      <label class="block text-sm text-content-muted sm:hidden">
        Type
      </label>
      {{ getTranslation(entry) }}
    </div>
    <div class="px-3 py-4 sm:py-1 self-center wrap-anywhere sm:col-span-3 text-right font-medium tabular-nums text-content">
      <label class="block text-sm text-content-muted sm:hidden">
        Amount
      </label>
      {{ entry.amount ? formatNumber(entry.amount) : '' }}
    </div>
    <div class="px-3 py-4 sm:py-1 self-center wrap-anywhere sm:col-span-3 text-right font-medium tabular-nums text-content">
      <label class="block text-sm text-content-muted sm:hidden">
        Balance
      </label>
      {{ entry.balance ? formatNumber(entry.balance) : '' }}
    </div>
    <div class="px-6 sm:px-3 py-4 sm:py-1 self-center truncate text-right sm:col-span-2 col-span-2">
      <span class="sr-only">Expand</span>
      <button
        type="button"
        :class="[expanded ? 'text-content-secondary bg-surface-strong hover:text-content': 'text-content-muted hover:text-content-secondary','inline-flex items-center p-1 border border-transparent rounded-full shadow-xs focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-offset-surface-raised focus:ring-focus', 'transition ease-in-out duration-200']"
        @click="toggle"
      >
        <svg
          :class="['h-5 w-5 transform transition ease-in-out duration-200', expanded ? 'rotate-180' : 'rotate-0']"
          xmlns="http://www.w3.org/2000/svg"
          viewBox="0 0 20 20"
          fill="currentColor"
        >
          <path
            fill-rule="evenodd"
            d="M14.707 12.707a1 1 0 01-1.414 0L10 9.414l-3.293 3.293a1 1 0 01-1.414-1.414l4-4a1 1 0 011.414 0l4 4a1 1 0 010 1.414z"
            clip-rule="evenodd"
          />
        </svg>
      </button>
    </div>
    <ExtendedWalletJournalRowComponent
      v-if="expanded"
      class="col-span-2 sm:col-span-12 px-6 sm:px-3 py-4 sm:py-1"
      :entry="entry"
    />
  </li>
</template>

<script setup>
import { ref } from "vue";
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

const expanded = ref(false)

function getTranslation(entry) {
    let string = 'web::wallet_journal.' + _.toString(entry.ref_type)

    return trans(string)
}

function toggle() {
    expanded.value = !expanded.value
}
</script>

<style scoped>

</style>
