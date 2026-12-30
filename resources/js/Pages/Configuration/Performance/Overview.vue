<template>
  <div class="space-y-6">
    <PageHeader :page-title="pageTitle" />

    <Deferred data="data">
      <template #fallback>
        <Card>
          <div class="h-64 animate-pulse rounded bg-surface-strong sm:h-96" />
        </Card>
      </template>

      <Card>
        <div
          v-if="data.length > 0"
          class="relative h-64 sm:h-96"
        >
          <Line
            :data="chartData"
            :options="chartOptions"
          />
        </div>
        <p
          v-else
          class="text-sm text-content-muted"
        >
          No finished updates yet.
        </p>
      </Card>
    </Deferred>
  </div>
</template>

<script setup>
import { computed, ref } from "vue";
import { useMutationObserver } from "@vueuse/core";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import { Deferred } from "@inertiajs/vue3";
import { attempt, groupBy, isEqual, isError, isPlainObject, map, sortBy, truncate } from 'lodash'
import {Line} from 'vue-chartjs'
import {
  CategoryScale,
  Chart as ChartJS,
  Legend,
  LinearScale,
  LineElement,
  PointElement,
  Tooltip,
} from "chart.js";
import Card from "@/Shared/Layout/Cards/Card.vue";
import dayjs from "dayjs";
import duration from "dayjs/plugin/duration";
import relativeTime from "dayjs/plugin/relativeTime";

const pageTitle = 'Server Performance'

const props = defineProps({
  // Deferred prop: the full BatchStatistic series charted below.
  data: {
    type: Array,
    default: () => [],
  },
})

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    Legend,
    Tooltip,
);

dayjs.extend(duration)
dayjs.extend(relativeTime)

// A canvas cannot resolve CSS variables, so read them again whenever the theme class changes.
function readColors() {
  const styles = getComputedStyle(document.documentElement)

  return {
    lines: ['--accent', '--warning-icon', '--success-icon', '--danger-icon'].map((name) => styles.getPropertyValue(name)),
    grid: styles.getPropertyValue('--line'),
    text: styles.getPropertyValue('--content-muted'),
  }
}

const colors = ref(readColors())

useMutationObserver(document.documentElement, () => colors.value = readColors(), {attributeFilter: ['class']})

const humanize = (seconds) => dayjs.duration(seconds, 's').humanize()

const parseConfiguration = (configuration) => {
  const parsed = attempt(JSON.parse, configuration)

  return isError(parsed) ? configuration : parsed
}

const processCount = (configuration) => configuration.maxProcesses ?? configuration.processes

// The stored JSON starts the same for every configuration, so the label names what differs.
const configurationLabel = (configuration, others) => {
  if (configuration === null) {
    return 'Unknown configuration'
  }

  if (! isPlainObject(configuration)) {
    return truncate(String(configuration), {length: 45})
  }

  const sameCount = others.filter((other) => isPlainObject(other) && processCount(other) === processCount(configuration))
  const differences = Object.keys(configuration)
    .filter((key) => sameCount.some((other) => ! isEqual(other[key], configuration[key])))
    .map((key) => `${key}: ${JSON.stringify(configuration[key])}`)

  return truncate([`${processCount(configuration) ?? '?'} processes`, ...differences].join(', '), {length: 45})
}

const chartData = computed(() => {
  const statistics = sortBy(props.data, ({finished_at}) => new Date(finished_at))
  const series = Object.entries(groupBy(statistics, 'queue_balancing_configuration'))
  const configurations = series.map(([configuration]) => parseConfiguration(configuration))

  return {
    labels: map(statistics, 'finished_at'),
    datasets: series.map(([, entries], index) => {
      const color = colors.value.lines[index % colors.value.lines.length]

      return {
        label: configurationLabel(configurations[index], configurations),
        data: entries.map((entry) => ({x: entry.finished_at, y: entry.duration})),
        borderColor: color,
        backgroundColor: color,
        pointHoverBorderColor: color,
        pointHoverBackgroundColor: color,
      }
    }),
  }
})

const chartOptions = computed(() => ({
  responsive: true,
  maintainAspectRatio: false,
  animation: false,

  plugins: {
    legend: {
      labels: {
        color: colors.value.text,
      },
    },
    tooltip: {
      callbacks: {
        title: ([item]) => dayjs(item.label).format('YYYY-MM-DD HH:mm'),
        label: ({dataset, parsed}) => `${dataset.label}: ${humanize(parsed.y)}`,
      }
    },
  },
  scales: {
    x: {
      grid: {
        color: colors.value.grid,
      },
      ticks: {
        display: false,
      }
    },
    y: {
      grid: {
        color: colors.value.grid,
      },
      ticks: {
        color: colors.value.text,
        callback: humanize,
      }
    }
  }
}))
</script>
