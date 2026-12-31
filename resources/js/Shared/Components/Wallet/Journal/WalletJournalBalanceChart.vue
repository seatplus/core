<template>
  <CardWithHeader>
    <template #header>
      <div class="flex gap-4">
        <EntityByIdBlock
          :id="id"
          class="min-w-0 grow"
        />
        <div class="shrink-0 text-right text-sm text-content-muted">
          {{ trans('Balance') }}
        </div>
      </div>
    </template>
    <div class="relative max-h-48 overflow-y-auto">
      <DeferredContent :data="balanceKey">
        <Line
          :data="chartData"
          :options="chartOptions"
        />
      </DeferredContent>
    </div>
  </CardWithHeader>
</template>

<script setup>
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import {Line} from 'vue-chartjs'
import {computed, ref} from "vue";
import {useMutationObserver} from "@vueuse/core";
import {usePage} from "@inertiajs/vue3";
import {CategoryScale, Chart, Colors, LinearScale, LineElement, PointElement, Tooltip} from 'chart.js';
import { useTranslations } from "@/composables/useTranslations";

Chart.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    Tooltip,
    Colors
);

const { formatNumber, numberLocale } = useLocaleFormat()
const { trans } = useTranslations()

const props = defineProps({
  id: {
    required: true,
    type: Number
  },
  division: {
    required: false,
    type: Object,
    default: () => {}
  }
})

const page = usePage()

// Balance points arrive as a deferred page prop (WalletsController /
// CorporationWalletController): keyed per character, or per corporation+division.
// Replaces the old axios/route fetch — no axios, no Ziggy.
const balanceKey = computed(() => props.division
  ? `balance_${props.id}_${props.division.division_id}`
  : `balance_${props.id}`)

const results = computed(() => page.props[balanceKey.value] ?? [])

// A canvas cannot resolve CSS variables, so read them again whenever the theme class changes.
const readColors = () => {
  const styles = getComputedStyle(document.documentElement)

  return {
    line: styles.getPropertyValue('--accent'),
    grid: styles.getPropertyValue('--line'),
    ticks: styles.getPropertyValue('--content-muted'),
  }
}

const colors = ref(readColors())

useMutationObserver(document.documentElement, () => colors.value = readColors(), {attributeFilter: ['class']})

const chartOptions = computed(() => ({
  responsive: true,
  maintainAspectRatio: false,
  animation: false,
  locale: numberLocale(),
  legend: {
    display: false
  },
  scales: {
    x: {
      grid: {
        color: colors.value.grid
      },
      ticks: {
        color: colors.value.ticks,
        source: 'auto',
        autoSkip: true,
      }
    },
    y: {
      grid: {
        color: colors.value.grid
      },
      ticks: {
        color: colors.value.ticks,
        beginAtZero: true,
        callback: function(value) {
          return 'ISK ' + formatNumber(value);
        }
      }
    },
  }
}))

const chartData = computed(() => {
  return {
    labels: _.map(results.value, (result) => result.x),
    datasets: [{
      label: 'ISK',
      data: _.map(results.value, (result) => result.y),
      borderWidth: 3,
      fill: false,
      borderColor: colors.value.line
    }]
  }
})

</script>


