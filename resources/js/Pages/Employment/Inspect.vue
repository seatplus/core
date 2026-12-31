<template>
  <div class="space-y-4">
    <PageHeader :page-title="trans('Inspect: :name', { name: recruit.main_character?.name ?? trans('Member') })" />

    <p class="text-sm text-content-muted">
      {{ trans('Review the Assets, Wallets and Contracts of this member against the corporation watchlist.') }}
    </p>

    <TabComponent
      :recruit="recruit"
      :watchlist="watchlist"
      :target-corporation="targetCorporation"
      :location-url="locationUrl"
    />
  </div>
</template>

<script setup>
import { provide } from "vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import TabComponent from "@/Shared/Components/CharacterInspection/TabComponent.vue";
import { contract, item, location } from "@/actions/Seatplus/Web/Http/Controllers/Employment/ObservationController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
  recruit: {
    required: true,
    type: Object,
  },
  watchlist: {
    required: true,
    type: Object,
  },
  targetCorporation: {
    required: true,
    type: Object,
  },
});

const member = { corporation_id: props.targetCorporation.corporation_id, user: props.recruit.id };

provide("inspectionUrls", {
  item: (item_id) => item.url({ ...member, item_id }),
  contract: (contract_id) => contract.url({ ...member, contract_id }),
});

function locationUrl(location_id, options) {
  return location.url({ ...member, location_id }, options);
}
</script>
