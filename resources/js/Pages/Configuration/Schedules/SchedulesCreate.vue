<template>
  <div class="space-y-6">
    <PageHeader
      page-title="Create Schedule"
      :breadcrumbs="breadcrumbs"
    />

    <div class="overflow-hidden rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line">
      <div class="grid grid-cols-1 gap-5 p-4 sm:grid-cols-2 sm:p-6">
        <InputGroup
          for="expression"
          label="Schedule"
        >
          <SeatPlusSelect
            id="expression"
            v-model="form.expression"
          >
            <option
              v-for="(cronExpression, description) in cron"
              :key="cronExpression"
              :value="cronExpression"
            >
              {{ description }}
            </option>
          </SeatPlusSelect>
        </InputGroup>
        <InputGroup
          for="job"
          label="Job"
        >
          <SeatPlusSelect
            id="job"
            v-model="form.job"
          >
            <option
              v-for="jobName in jobs"
              :key="jobName"
              :value="jobName"
              :title="jobName"
            >
              {{ readableJobName(jobName) }}
            </option>
          </SeatPlusSelect>
        </InputGroup>
      </div>
      <div class="bg-surface-muted px-4 py-3 text-right sm:px-6">
        <Button
          variant="primary"
          :is-inertia-button="false"
          :disabled="!form.expression || !form.job || form.processing"
          @click="form.post(SchedulesPost.url())"
        >
          Save
        </Button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { useForm } from '@inertiajs/vue3';
import InputGroup from "@/Shared/InputGroup.vue"
import SeatPlusSelect from "@/Shared/SeatPlusSelect.vue"
import Button from "@/Shared/Layout/Button.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import { readableJobName } from "@/Functions/readableJobName";
import SchedulesIndex from "@/actions/Seatplus/Web/Http/Controllers/Configuration/Schedules/SchedulesIndex";
import SchedulesPost from "@/actions/Seatplus/Web/Http/Controllers/Configuration/Schedules/SchedulesPost";

defineProps({
    cron: {
        type: Object,
        required: true
    },
    jobs: {
        type: Array,
        required: true
    },
    activeSidebarElement: {
        type: String,
        required: true
    }
});

const form = useForm({
    expression: '',
    job: '',
})

const breadcrumbs = [{ name: 'Schedules', route: SchedulesIndex.url() }]
</script>
