<template>
  <div class="space-y-1 text-sm wrap-anywhere">
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
      <span class="font-medium text-content">{{ types[contract.type ?? 'unknown'] ?? readableEnum(contract.type) }}</span>
      <Badge :variant="statusVariants[contract.status]">
        {{ statuses[contract.status ?? 'unknown'] ?? readableEnum(contract.status) }}
      </Badge>
    </div>
    <p
      v-if="contract.title"
      class="text-content-muted"
    >
      {{ contract.title }}
    </p>
    <p
      v-for="location in locations"
      :key="location.label"
      class="flex gap-1.5 text-content-secondary"
    >
      <MapPinIcon
        class="shrink-0 h-5 w-5 text-content-subtle"
        aria-hidden="true"
      />
      <span class="min-w-0">
        <span
          class="text-content-muted"
          :class="{ 'sr-only': !isCourier }"
        >{{ location.label }}</span>
        {{ location.name }}
      </span>
    </p>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { MapPinIcon } from "@heroicons/vue/20/solid";
import Badge from "@/Shared/Layout/Badge.vue";
import { readableEnum } from "@/Functions/readableEnum";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    contract: {
        required: true,
        type: Object
    }
});

const statusVariants = {
    in_progress: 'accent',
    finished: 'success',
    finished_issuer: 'success',
    finished_contractor: 'success',
    failed: 'danger',
    rejected: 'danger',
}

const types = computed(() => ({
    auction: trans('Auction'),
    courier: trans('Courier'),
    item_exchange: trans('Item exchange'),
    loan: trans('Loan'),
    unknown: trans('Unknown'),
}))

const statuses = computed(() => ({
    outstanding: trans('Outstanding'),
    in_progress: trans('In progress'),
    finished: trans('Finished'),
    finished_issuer: trans('Finished issuer'),
    finished_contractor: trans('Finished contractor'),
    cancelled: trans('Cancelled'),
    rejected: trans('Rejected'),
    failed: trans('Failed'),
    deleted: trans('Deleted'),
    reversed: trans('Reversed'),
    unknown: trans('Unknown'),
}))

const isCourier = computed(() => props.contract.type === 'courier')

const locationName = (location) => location?.name ?? location?.locatable?.name ?? trans('Unknown location')

const locations = computed(() => isCourier.value
    ? [
        { label: trans('From'), name: locationName(props.contract.start_location) },
        { label: trans('To'), name: locationName(props.contract.end_location) },
    ]
    : [{ label: trans('Location'), name: locationName(props.contract.start_location) }])
</script>
