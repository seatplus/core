<template>
  <StickyHeaderTableRow
    :number-columns="countColumns"
    data-test="contract-row"
    class="max-sm:py-2"
  >
    <StickyHeaderCell
      :cell="columns[0]"
      class="max-sm:py-2 sm:py-3 sm:pr-0"
    >
      <ContractTypeComponent :contract="contract" />
    </StickyHeaderCell>
    <StickyHeaderCell
      :cell="columns[1]"
      class="max-sm:py-2 sm:py-3 sm:pr-0"
    >
      <IssuerComponent :contract="contract" />
    </StickyHeaderCell>
    <StickyHeaderCell
      :cell="columns[2]"
      class="max-sm:py-2 sm:py-3 sm:pr-0"
    >
      <AssigneeComponent :contract="contract" />
    </StickyHeaderCell>
    <StickyHeaderCell
      :cell="columns[3]"
      class="max-sm:py-2 sm:py-3 sm:pr-0"
    >
      <DetailsComponent :contract="contract" />
    </StickyHeaderCell>
    <!-- The button names itself, so the cell needs no label on phones. -->
    <StickyHeaderCell
      v-if="contract.items > 0"
      :cell="{ ...columns[4], label: '' }"
      class="max-sm:py-2 sm:py-3 sm:pl-0 sm:text-right"
    >
      <ExpandContractComponent
        :character-id="characterId"
        :contract="contract"
      />
    </StickyHeaderCell>
  </StickyHeaderTableRow>
</template>

<script setup>
import StickyHeaderTableRow from "@/Shared/Layout/Table/StickyHeaderTableRow.vue";
import StickyHeaderCell from "@/Shared/Layout/Table/StickyHeaderCell.vue";
import ExpandContractComponent from "./ExpandContractComponent.vue";
import IssuerComponent from "./Cells/IssuerComponent.vue";
import AssigneeComponent from "./Cells/AssigneeComponent.vue";
import ContractTypeComponent from "./Cells/ContractTypeComponent.vue";
import DetailsComponent from "./Cells/DetailsComponent.vue";

defineProps({
    contract: {
        required: true,
        type: Object,
    },
    // The StickyHeaderTable slot's column definitions + count, threaded through so
    // the cells lay out identically whether fed by InfiniteScroll or the helper.
    columns: {
        required: true,
        type: Array,
    },
    countColumns: {
        required: true,
        type: Number,
    },
    characterId: {
        required: true,
        type: Number,
    },
});
</script>
