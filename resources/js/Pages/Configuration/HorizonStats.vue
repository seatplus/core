<template>
  <div>
    <SectionHeading>
      Horizon worker stats
      <template #actions>
        <Button
          external
          :href="horizonUrl"
          variant="link"
        >
          Open Horizon
        </Button>
      </template>
    </SectionHeading>
    <dl class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
      <Card
        v-for="card in cards"
        :key="card.label"
        class="flex items-center gap-4"
      >
        <div class="shrink-0 rounded-md bg-accent-soft p-3 text-accent-soft-content">
          <component
            :is="card.icon"
            class="h-6 w-6"
            aria-hidden="true"
          />
        </div>
        <div class="min-w-0">
          <dt class="text-sm leading-5 text-content-muted">
            {{ card.label }}
          </dt>
          <dd
            class="text-2xl leading-8 font-semibold tabular-nums capitalize"
            :class="card.isAlarming ? 'text-danger-content' : 'text-content'"
          >
            {{ card.value ?? '–' }}
          </dd>
        </div>
      </Card>
    </dl>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted } from "vue";
import { router, usePage } from '@inertiajs/vue3'
import {
    ExclamationTriangleIcon,
    PauseCircleIcon,
    PlayCircleIcon,
    QuestionMarkCircleIcon,
    QueueListIcon,
    StopCircleIcon,
} from "@heroicons/vue/24/outline";
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import { index as horizonIndex } from "@/routes/horizon";

const STATUS_ICONS = {
    running: PlayCircleIcon,
    inactive: StopCircleIcon,
    paused: PauseCircleIcon,
}

const page = usePage()

// queueStats is an optional prop, so it is missing until the first partial reload has answered.
const stats = computed(() => page.props.queueStats ?? {})

const cards = computed(() => [
    { label: 'Worker load', value: stats.value.queue_count, icon: QueueListIcon },
    { label: 'Error count', value: stats.value.error_count, icon: ExclamationTriangleIcon, isAlarming: stats.value.error_count > 0 },
    { label: 'Status', value: stats.value.status, icon: STATUS_ICONS[stats.value.status] ?? QuestionMarkCircleIcon },
])

const horizonUrl = horizonIndex.url()

let timer = null

function refreshStats() {
    router.reload({ only: ['queueStats'] })
}

onMounted(() => {
    refreshStats()

    timer = setInterval(refreshStats, 5000)
})

onBeforeUnmount(() => clearInterval(timer))
</script>
