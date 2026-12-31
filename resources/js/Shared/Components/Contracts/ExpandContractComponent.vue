<template>
  <Button
    v-if="contract.items > 0"
    variant="link"
    :external="! inspectionUrls"
    :href="inspectionUrls ? undefined : url"
    @click.stop.prevent="open()"
  >
    <ArrowsPointingOutIcon
      class="shrink-0 h-5 w-5"
      aria-hidden="true"
    />
    <span class="@3xl:sr-only">{{ trans('Open contract') }}</span>
  </Button>
  <WithDismissButtonModal
    v-model="openModal"
    width="5xl"
  >
    <DialogTitle
      :as="SectionHeading"
      :level="3"
    >
      {{ trans('Contract Details') }}
    </DialogTitle>
    <ContractDetailsComponent
      v-if="contractDetails"
      :contract="contractDetails"
      class="mt-4"
    />
  </WithDismissButtonModal>
</template>
<script setup>
import Button from "@/Shared/Layout/Button.vue";
import {ArrowsPointingOutIcon} from "@heroicons/vue/20/solid";
import {inject, ref} from "vue";
import WithDismissButtonModal from "@/Shared/Modals/WithDismissButtonModal.vue";
import {DialogTitle} from "@headlessui/vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import ContractDetailsComponent from "./ContractDetailsComponent.vue";
import { useHttp } from "@inertiajs/vue3";
import { getContractDetails } from "@/actions/Seatplus/Web/Http/Controllers/Character/ContractsController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    contract: {
        required: true,
        type: Object
    },
    characterId: {
        required: true,
        type: Number
    }
});

const http = useHttp({})
const openModal = ref(false)
const contractDetails = ref()

const inspectionUrls = inject('inspectionUrls', null)
const url = inspectionUrls?.contract(props.contract.contract_id)
    ?? getContractDetails.url({character_id: props.characterId, contract_id: props.contract.contract_id})

const fetchDetails = async () => {
    const details = await http.get(url, { headers: { 'X-Modal': true } })
    contractDetails.value = details[0]
}

const open = () => {
    if(!contractDetails.value) {
        fetchDetails()
    }
    openModal.value = true
}
</script>
