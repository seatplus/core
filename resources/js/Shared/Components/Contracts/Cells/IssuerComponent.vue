<template>
  <ContractParty
    :id="contract.for_corporation ? contract.issuer_corporation_id : contract.issuer_id"
    :secondary-id="contract.for_corporation ? contract.issuer_id : undefined"
    :with-alliance="withAlliance"
    :secondary-label="trans('Issued by')"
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
