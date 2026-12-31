<template>
  <ContractParty
    :id="contract.assignee_id"
    :secondary-id="contract.acceptor_id !== contract.assignee_id ? contract.acceptor_id : undefined"
    secondary-label="Accepted by"
  />
</template>

<script setup>
import ContractParty from "./ContractParty.vue";

defineProps({
    contract: {
        required: true,
        type: Object
    }
});
</script>
