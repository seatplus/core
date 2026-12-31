<template>
  <CardWithHeader>
    <template #header>
      <div class="flex gap-4">
        <EntityByIdBlock
          :id="id"
          class="min-w-0 grow"
        />
        <div class="shrink-0 text-right text-sm text-content-muted">
          {{ trans('Journal') }}
        </div>
      </div>
    </template>
    <!-- scroll-region: lets Inertia track/restore this custom scroll container's
         position, so <InfiniteScroll> merges the next page without jumping to top. -->
    <div
      class="@container relative max-h-96 overflow-y-auto"
      scroll-region=""
    >
      <div class="hidden @min-[34rem]:grid @min-[34rem]:grid-cols-[6.5rem_minmax(0,1fr)_11rem_2.75rem] z-10 sticky top-0 border-t border-b border-line bg-surface-muted text-sm font-medium text-content-muted">
        <div class="px-3 py-1">
          {{ trans('Date') }}
        </div>
        <div class="px-3 py-1">
          {{ trans('Type') }}
        </div>
        <div class="px-3 py-1 text-right">
          <div>{{ trans('Amount') }}</div>
          <div class="font-normal">
            {{ trans('Balance') }}
          </div>
        </div>
        <div class="px-3 py-1">
          <span class="sr-only">{{ trans('Expand') }}</span>
        </div>
      </div>

      <!-- Character + corporation wallets both use native Inertia infinite scroll
           over a page scroll prop (keyed per character, or per corporation+division). -->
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
            <WalletJournalRowComponent
              v-for="(entry, index) in journalEntries"
              :key="entry.id"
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
import WalletJournalRowComponent from "./WalletJournalRowComponent.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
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
    },
    filters: {
        required: false,
        type: Object,
        default: () => new Object()
    }
});

const page = usePage();

// The journal is delivered as a page scroll prop (WalletsController /
// CorporationWalletController::index): keyed per character, or per
// corporation+division for corporate wallets, and consumed by
// <InfiniteScroll :data="scrollKey">.
const scrollKey = computed(() => props.division
    ? `journal_${props.id}_${props.division.division_id}`
    : `journal_${props.id}`)

const scrollBodyId = computed(() => props.division
    ? `journal-body-${props.id}-${props.division.division_id}`
    : `journal-body-${props.id}`)

const journalEntries = computed(() => page.props[scrollKey.value]?.data ?? [])
</script>
