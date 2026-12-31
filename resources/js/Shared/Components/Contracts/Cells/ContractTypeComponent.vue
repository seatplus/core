<template>
  <div class="space-y-1 text-sm wrap-anywhere">
    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
      <span class="font-medium text-content">{{ readableEnum(contract.type) }}</span>
      <Badge :variant="statusVariants[contract.status]">
        {{ readableEnum(contract.status) }}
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

const isCourier = computed(() => props.contract.type === 'courier')

const locationName = (location) => location?.name ?? location?.locatable?.name ?? 'Unknown location'

const locations = computed(() => isCourier.value
    ? [
        { label: 'From', name: locationName(props.contract.start_location) },
        { label: 'To', name: locationName(props.contract.end_location) },
    ]
    : [{ label: 'Location', name: locationName(props.contract.start_location) }])
</script>
