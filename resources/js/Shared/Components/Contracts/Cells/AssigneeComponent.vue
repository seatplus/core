<template>
  <ContractParty
    :id="contract.assignee_id"
    :secondary-id="contract.acceptor_id !== contract.assignee_id ? contract.acceptor_id : undefined"
    :with-alliance="withAlliance"
    :secondary-label="trans('Accepted by')"
  />
</template>

<script setup>
import ContractParty from "./ContractParty.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

defineProps({
    contract: {
        required: true,
        type: Object
    },
    withAlliance: {
        required: false,
        type: Boolean,
        default: true
    }
});
</script>
