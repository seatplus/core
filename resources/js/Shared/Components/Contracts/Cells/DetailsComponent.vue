<template>
  <dl class="space-y-1 text-sm">
    <div
      v-for="amount in amounts"
      :key="amount.label"
      :data-test="amount.hook"
      class="flex flex-wrap justify-between gap-x-4"
    >
      <dt class="text-content-muted">
        {{ amount.label }}
      </dt>
      <dd class="ml-auto text-right font-medium tabular-nums wrap-anywhere text-content">
        {{ formatNumber(amount.value) }}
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

const amounts = computed(() => [
    { label: trans('Price'), value: props.contract.price ?? 0, hook: 'contract-price' },
    ...[
        { label: trans('Reward'), value: props.contract.reward, hook: 'contract-reward' },
        { label: trans('Collateral'), value: props.contract.collateral },
        { label: trans('Volume (m³)'), value: props.contract.volume },
    ].filter(({ value }) => value > 0),
])
</script>
