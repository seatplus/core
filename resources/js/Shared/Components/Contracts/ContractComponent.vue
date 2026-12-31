<template>
  <CardWithHeader>
    <template #header>
      <div class="flex gap-4">
        <EntityByIdBlock
          :id="id"
          class="min-w-0 grow"
        />
        <div class="shrink-0 text-right text-sm text-content-muted">
          {{ trans('Contracts') }}
        </div>
      </div>
    </template>

    <!-- scroll-region keeps the position of this container when the next page merges in. -->
    <div
      class="@container relative max-h-96 overflow-y-auto"
      scroll-region=""
    >
      <DeferredContent :data="scrollKey">
        <EmptyState
          v-if="scrollEntries.length === 0"
          :title="trans('No contracts')"
        />
        <InfiniteScroll
          v-else
          :data="scrollKey"
          :items-element="`#${scrollBodyId}`"
          preserve-url
        >
          <StickyHeaderTable
            :header-titles="headerTitles"
            :grid-class="gridClass"
            :body-id="scrollBodyId"
          >
            <template #default="slotProps">
              <ContractRowComponent
                v-for="contract in scrollEntries"
                :key="contract.contract_id"
                :contract="contract"
                :columns="slotProps.columns"
                :grid-class="gridClass"
                :character-id="id"
              />
            </template>
          </StickyHeaderTable>
        </InfiniteScroll>
      </DeferredContent>
    </div>
  </CardWithHeader>
</template>

<script setup>
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import { computed } from "vue";
import { InfiniteScroll, usePage } from "@inertiajs/vue3";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import StickyHeaderTable from "@/Shared/Layout/Table/StickyHeaderTable.vue";
import ContractRowComponent from "./ContractRowComponent.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    id: {
        required: true,
        type: Number
    },
    type: {
        required: false,
        type: String,
        default: 'character'
    },
    scrollKey: {
        required: true,
        type: String,
    },
});

const page = usePage();

const headerTitles = computed(() => [
    {title: trans('Contract'), singleRowElement: true},
    {title: trans('Issuer'), singleRowElement: true},
    {title: trans('Assignee'), singleRowElement: true},
    {title: trans('Amounts'), singleRowElement: true},
    {title: trans('Content'), singleRowElement: true, srOnly: true},
])

// The names of the parties need more width than the wrapping texts of the contract.
const gridClass = '@3xl:grid-cols-[minmax(0,1fr)_minmax(0,1.35fr)_minmax(0,1.35fr)_14rem_3.5rem]'

const scrollBodyId = computed(() => `contracts-body-${props.id}`)

const scrollEntries = computed(() => page.props[props.scrollKey]?.data ?? [])
</script>
