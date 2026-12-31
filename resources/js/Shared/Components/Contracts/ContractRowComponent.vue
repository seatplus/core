<template>
  <StickyHeaderTableRow
    :grid-class="gridClass"
    data-test="contract-row"
    class="@max-3xl:py-2"
  >
    <StickyHeaderCell
      :cell="columns[0].label"
      class="@max-3xl:py-2 @3xl:py-3 pr-2"
    >
      <IssuerComponent
        :contract="contract"
        :with-alliance="false"
      />
    </StickyHeaderCell>
    <StickyHeaderCell
      :cell="columns[1].label"
      class="@max-3xl:py-2 @3xl:py-3 pr-2"
    >
      <AssigneeComponent
        :contract="contract"
        :with-alliance="false"
      />
    </StickyHeaderCell>
    <!-- The block explains itself and the button names itself, so both cells need no label on phones. -->
    <StickyHeaderCell
      :cell="{ ...columns[2], label: '' }"
      class="space-y-1 @max-3xl:py-2 @3xl:py-3 @3xl:pr-0"
    >
      <ContractTypeComponent :contract="contract" />
      <DetailsComponent :contract="contract" />
    </StickyHeaderCell>
    <StickyHeaderCell
      v-if="contract.items > 0"
      :cell="{ ...columns[3], label: '' }"
      class="@max-3xl:py-2 @3xl:py-3 @3xl:pl-0 @3xl:text-right"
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
    columns: {
        required: true,
        type: Array,
    },
    gridClass: {
        required: true,
        type: String,
    },
    characterId: {
        required: true,
        type: Number,
    },
});
</script>
