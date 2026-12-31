<template>
  <CardWithHeader>
    <template #header>
      <div class="flex gap-4">
        <EntityByIdBlock
          :id="id"
          class="min-w-0 grow"
        />
        <div class="shrink-0 text-right text-sm text-content-muted">
          {{ trans('Transaction') }}
        </div>
      </div>
    </template>

    <!-- scroll-region: lets Inertia track/restore this custom scroll container so
         <InfiniteScroll> merges the next page without jumping to top. -->
    <div
      class="relative max-h-96 overflow-y-auto"
      scroll-region=""
    >
      <div class="hidden sm:grid sm:grid-cols-12 sm:gap-x-0 sm:gap-y-0.5 grid-flow-row z-10 sticky top-0 border-t border-b border-line bg-surface-muted text-sm font-medium text-content-muted">
        <div class="px-6 sm:px-3 py-1 col-span-2">
          {{ trans('Date') }}
        </div>
        <div class="px-6 sm:px-3 py-1 col-span-2">
          <span class="sr-only">{{ trans('Bought or Sold') }}</span>
        </div>
        <div class="px-6 sm:px-3 py-1 col-span-5">
          {{ trans('Type') }}
        </div>
        <div class="px-6 sm:px-3 py-1 col-span-2 text-right">
          {{ trans('Total') }}
        </div>
        <div class="px-6 sm:px-3 py-1 col-span-1">
          <span class="sr-only">{{ trans('Expand') }}</span>
        </div>
      </div>

      <DeferredContent :data="scrollKey">
        <InfiniteScroll
          :data="scrollKey"
          :items-element="`#${scrollBodyId}`"
          preserve-url
        >
          <ul
            :id="scrollBodyId"
            class="relative z-0"
          >
            <WalletTransactionRowComponent
              v-for="(entry, index) in transactionEntries"
              :key="entry.transaction_id"
              :entry="entry"
              :even="index%2"
            />
          </ul>
        </InfiniteScroll>
      </DeferredContent>
    </div>
  </CardWithHeader>
</template>

<script setup>
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import { computed } from "vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import WalletTransactionRowComponent from "./WalletTransactionRowComponent.vue";
import { InfiniteScroll, usePage } from "@inertiajs/vue3";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    id: {
        required: true,
        type: Number
    },
    division: {
        required: false,
        type: Object,
        default: () => {}
    }
});

const page = usePage();

// Delivered as a page scroll prop (WalletsController / CorporationWalletController):
// keyed per character, or per corporation+division for corporate wallets.
const scrollKey = computed(() => props.division
    ? `transaction_${props.id}_${props.division.division_id}`
    : `transaction_${props.id}`)

const scrollBodyId = computed(() => props.division
    ? `transaction-body-${props.id}-${props.division.division_id}`
    : `transaction-body-${props.id}`)

const transactionEntries = computed(() => page.props[scrollKey.value]?.data ?? [])
</script>
