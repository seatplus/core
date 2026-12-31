<template>
  <div class="space-y-3">
    <RequiredScopesWarning :dispatch-transfer-object="dispatchTransferObject" />

    <PageHeader :page-title="trans('Character Wallets')">
      <template #primary>
        <DispatchUpdateButton />
      </template>
      <template #secondary>
        <EntitySelectionButton />
      </template>
    </PageHeader>

    <div class="space-y-4">
      <WalletFilter
        v-model="filter"
        :ref-types="ref_types"
        :disabled="! areJournalsLoaded"
      />
      <WalletComponent
        v-for="character_id of character_ids"
        :id="character_id"
        :key="character_id"
        :filters="{ref_type: filter}"
      />
    </div>
  </div>
</template>

<script setup>
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import WalletComponent from "@/Shared/Components/Wallet/WalletComponent.vue";
import EntitySelectionButton from "@/Shared/Components/SlideOver/EntitySelectionButton.vue";
import DispatchUpdateButton from "@/Shared/Components/SlideOver/DispatchUpdateButton.vue";
import RequiredScopesWarning from "@/Shared/SidebarLayout/RequiredScopesWarning.vue";
import WalletFilter from "@/Shared/Components/Wallet/WalletFilter.vue";
import { useJournalFilter } from "@/composables/useJournalFilter";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    dispatchTransferObject: {
        required: true,
        type: Object
    },
    // eslint-disable-next-line vue/prop-name-casing -- controller-provided Inertia prop; mirrors the PHP payload key
    character_ids: {
        required: true,
        type: Array
    },
    // Available ref_type options for the filter (WalletsController::index) —
    // passed as a prop so the filter needs no autosuggest endpoint (no axios/Ziggy).
    // eslint-disable-next-line vue/prop-name-casing -- controller-provided Inertia prop; mirrors the PHP payload key
    ref_types: {
        required: false,
        type: Array,
        default: () => []
    }
});
const { filter, areJournalsLoaded } = useJournalFilter(() => props.character_ids)
</script>
