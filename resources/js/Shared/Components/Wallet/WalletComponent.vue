<template>
  <SectionHeading
    v-if="division"
    :level="3"
    class="pb-5 border-b border-line"
  >
    {{ division.name }}
  </SectionHeading>
  <div class="@container">
    <div class="grid grid-cols-1 @6xl:grid-cols-2 gap-4">
      <WalletJournalBalanceChart
        :id="id"
        :division="division"
        class="@6xl:col-span-2"
      />
      <WalletJournalComponent
        :id="id"
        :key="filters"
        :division="division"
        :filters="filters"
      />
      <WalletTransactionComponent
        :id="id"
        :division="division"
      />
    </div>
  </div>
</template>

<script setup>
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import WalletJournalComponent from "./Journal/WalletJournalComponent.vue";
import WalletTransactionComponent from "./Transaction/WalletTransactionComponent.vue";
import WalletJournalBalanceChart from "./Journal/WalletJournalBalanceChart.vue";

defineProps({
    id: {
        required: true,
        type: Number
    },
    division: {
        required: false,
        type: Object,
        default: null
    },
    filters: {
        required: false,
        type: Object,
        default: () => new Object()
    }
});
</script>
