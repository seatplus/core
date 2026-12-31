<template>
  <Settings>
    <AppHead :app-title="trans('Schedules Settings')" />
    <StaticData
      :static-data="static_data"
      :has-new-static-data="has_new_static_data"
    />
    <ul class="divide-y divide-line">
      <WideListElement
        v-for="schedule of schedules"
        :key="schedule.id"
        :url="detailsUrl(schedule.id)"
      >
        <template #avatar>
          <ClockIcon
            class="h-8 w-8 text-content-subtle"
            aria-hidden="true"
          />
        </template>
        <template #upper_left>
          <span :title="schedule.job">{{ readableJobName(schedule.job) }}</span>
        </template>
        <template #lower_left>
          {{ schedule.expression in descriptions ? intervalLabel(descriptions[schedule.expression]) : schedule.expression }}
        </template>
        <template #navigation>
          <ChevronRightIcon
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </template>
      </WideListElement>
      <WideListElement :url="createUrl">
        <template #avatar>
          <DocumentPlusIcon
            class="h-8 w-8 text-content-subtle"
            aria-hidden="true"
          />
        </template>
        <template #upper_left>
          {{ trans('Create schedule') }}
        </template>
        <template #navigation>
          <ChevronRightIcon
            class="h-5 w-5 text-content-subtle"
            aria-hidden="true"
          />
        </template>
      </WideListElement>
    </ul>
  </Settings>
</template>

<script setup>
import { computed } from "vue";
import { ChevronRightIcon } from "@heroicons/vue/20/solid";
import { ClockIcon, DocumentPlusIcon } from "@heroicons/vue/24/outline";
import Settings from "@/Pages/Configuration/Settings.vue"
import WideListElement from "@/Shared/WideListElement.vue"
import AppHead from "@/Shared/AppHead.vue";
import { useIntervalLabel } from "@/composables/useIntervalLabel";
import StaticData from "./StaticData.vue";
import { readableJobName } from "@/Functions/readableJobName";
import ScheduleDetail from "@/actions/Seatplus/Web/Http/Controllers/Configuration/Schedules/ScheduleDetail";
import SchedulesCreate from "@/actions/Seatplus/Web/Http/Controllers/Configuration/Schedules/SchedulesCreate";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    schedules: {
        type: Array,
        required: true
    },
    expressions: {
        type: Object,
        required: true
    },
    static_data: {
        type: Object,
        required: true
    },
    has_new_static_data: {
        type: Boolean,
        default: undefined
    }
});

const { trans } = useTranslations()
const intervalLabel = useIntervalLabel()

const descriptions = computed(() => _.invert(props.expressions))

const createUrl = SchedulesCreate.url()

function detailsUrl(scheduleId) {
    return ScheduleDetail.url(scheduleId)
}
</script>
