<template>
  <BarWithUnderline
    v-if="hasWatchlist"
    :tabs="tabs"
    @select="changeActiveTab"
  />
  <ContractComponent
    v-for="character_id in characterIds"
    :id="character_id"
    :key="`${character_id}:${activeTabId}`"
    :scroll-key="activeTabId === 1 ? `watchlist_contracts_${character_id}` : `contracts_${character_id}`"
  />
</template>

<script setup>
import BarWithUnderline from "@/Shared/Layout/Tabs/BarWithUnderline.vue";
import {computed, ref} from "vue";
import ContractComponent from "@/Shared/Components/Contracts/ContractComponent.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    characterIds: {
        required: true,
        type: Array
    },
    watchlist: {
        required: true,
        type: Object
    }
});

const tabs = computed(() => [
    {id: 1, name: trans('Watchlisted Contracts')},
    {id: 2, name: trans('All Contracts')},
])

const changeActiveTab = (tab) => activeTabId.value = tab.id;

const hasWatchlist = computed(() => _.flattenDeep(Object.values(props.watchlist)).length > 0)

const activeTabId = ref(hasWatchlist.value ? 1 : 2)
  </script>