<template>
  <ContractParty
    :id="contract.for_corporation ? contract.issuer_corporation_id : contract.issuer_id"
    :secondary-id="contract.for_corporation ? contract.issuer_id : undefined"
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
    }
});
</script>
