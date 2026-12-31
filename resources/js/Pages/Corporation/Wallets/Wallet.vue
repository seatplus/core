<template>
  <RequiredScopesWarning :dispatch-transfer-object="dispatchTransferObject" />

  <PageHeader :page-title="trans('Corporation Wallets')">
    <template #primary>
      <DispatchUpdateButton />
    </template>
    <template #secondary>
      <EntitySelectionButton type="corporation" />
    </template>
  </PageHeader>

  <div class="space-y-4">
    <WalletComponent
      v-for="wallet_division of corporationDivisions"
      :id="wallet_division.corporation_id"
      :key="`corporation: ${wallet_division.corporation_id} | division ${wallet_division.division_id}`"
      :division="wallet_division"
    />
  </div>
</template>

<script setup>
import RequiredScopesWarning from "@/Shared/SidebarLayout/RequiredScopesWarning.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import DispatchUpdateButton from "@/Shared/Components/SlideOver/DispatchUpdateButton.vue";
import WalletComponent from "@/Shared/Components/Wallet/WalletComponent.vue";
import EntitySelectionButton from "@/Shared/Components/SlideOver/EntitySelectionButton.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

defineProps({
    corporationDivisions: {
        type: Array,
        required: true
    },
    dispatchTransferObject: {
        required: true,
        type: Object
    }
});
</script>
