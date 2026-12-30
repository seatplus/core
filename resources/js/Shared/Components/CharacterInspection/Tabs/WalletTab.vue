<template>
  <WalletFilter
    v-model="filter"
    :ref-types="page.props.ref_types"
    :disabled="! areJournalsLoaded"
  />
  <div
    v-for="character_id in characterIds"
    :key="`wallet component ${character_id}`"
    class="space-y-4"
  >
    <WalletJournalBalanceChart :id="character_id" />
    <WalletJournalComponent
      :id="character_id"
      :key="filter.join()"
    />
    <WalletTransactionComponent :id="character_id" />
  </div>
</template>

<script setup>
import { usePage } from "@inertiajs/vue3";
import WalletJournalBalanceChart from "@/Shared/Components/Wallet/Journal/WalletJournalBalanceChart.vue";
import WalletJournalComponent from "@/Shared/Components/Wallet/Journal/WalletJournalComponent.vue";
import WalletTransactionComponent from "@/Shared/Components/Wallet/Transaction/WalletTransactionComponent.vue";
import WalletFilter from "@/Shared/Components/Wallet/WalletFilter.vue";
import { useJournalFilter } from "@/composables/useJournalFilter";

const props = defineProps({
    characterIds: {
        required: true,
        type: Array
    }
});

const page = usePage();
const { filter, areJournalsLoaded } = useJournalFilter(() => props.characterIds);
</script>
