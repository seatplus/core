<template>
  <dl class="flex flex-wrap gap-x-5 gap-y-1 text-sm">
    <div
      v-for="amount in amounts"
      :key="amount.label"
      :data-test="amount.hook"
      class="flex min-w-0 gap-x-1.5"
    >
      <dt class="text-content-muted">
        {{ amount.label }}
      </dt>
      <dd class="min-w-0 font-medium tabular-nums wrap-anywhere text-content">
        {{ formatNumber(amount.value) }}{{ amount.unit }}
      </dd>
    </div>
  </dl>
</template>

<script setup>
import { computed } from "vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useTranslations } from "@/composables/useTranslations";

const { formatNumber } = useLocaleFormat()
const { trans } = useTranslations()

const props = defineProps({
    contract: {
        required: true,
        type: Object
    }
});

// The price of a courier contract is its reward, so a price of zero says nothing there.
const hasPrice = computed(() => props.contract.type !== 'courier' || props.contract.price > 0)

const amounts = computed(() => [
    ...(hasPrice.value ? [{ label: trans('Price'), value: props.contract.price ?? 0, hook: 'contract-price' }] : []),
    ...[
        { label: trans('Reward'), value: props.contract.reward, hook: 'contract-reward' },
        { label: trans('Collateral'), value: props.contract.collateral },
        { label: trans('Volume'), value: props.contract.volume, unit: ' m³' },
    ].filter(({ value }) => value > 0),
])
</script>
