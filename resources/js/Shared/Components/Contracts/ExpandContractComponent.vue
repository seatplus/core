<template>
  <component
    :is="inspectionUrls ? 'button' : 'a'"
    v-if="contract.items > 0"
    :type="inspectionUrls ? 'button' : undefined"
    :href="inspectionUrls ? undefined : url"
    class="inline-flex items-center gap-1.5 rounded-sm text-sm font-medium cursor-pointer text-accent hover:text-accent-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
    @click.stop.prevent="open()"
  >
    <ArrowsPointingOutIcon
      class="shrink-0 h-5 w-5"
      aria-hidden="true"
    />
    <span class="sm:sr-only">Open contract</span>
  </component>
  <teleport to="#destination">
    <WithDismissButtonModal
      v-model="openModal"
      width="5xl"
    >
      <DialogTitle
        as="h3"
        class="text-lg leading-6 font-medium text-content"
      >
        Contract Details
      </DialogTitle>
      <ContractDetailsComponent
        v-if="contractDetails"
        :contract="contractDetails"
        class="mt-4"
      />
    </WithDismissButtonModal>
  </teleport>
</template>
<script setup>
import {ArrowsPointingOutIcon} from "@heroicons/vue/20/solid";
import {inject, ref} from "vue";
import WithDismissButtonModal from "@/Shared/Modals/WithDismissButtonModal.vue";
import {DialogTitle} from "@headlessui/vue";
import ContractDetailsComponent from "./ContractDetailsComponent.vue";
import { useHttp } from "@inertiajs/vue3";
import { getContractDetails } from "@/actions/Seatplus/Web/Http/Controllers/Character/ContractsController";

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
