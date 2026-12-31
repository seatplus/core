<template>
  <div class="space-y-6">
    <PageHeader
      page-title="Edit Schedule"
      :breadcrumbs="breadcrumbs"
    />

    <Card :padded="false">
      <div class="grid grid-cols-1 gap-5 p-4 sm:grid-cols-2 sm:p-6">
        <SelectField
          id="expression"
          v-model="form.expression"
          label="Schedule"
          :error="form.errors.expression"
        >
          <option
            v-if="!isListed"
            :value="schedule.expression"
          >
            {{ schedule.expression }}
          </option>
          <option
            v-for="(cronExpression, description) in cron"
            :key="cronExpression"
            :value="cronExpression"
          >
            {{ description }}
          </option>
        </SelectField>
        <div>
          <p class="text-sm leading-5 font-medium text-content-secondary">
            Job
          </p>
          <p
            class="mt-1 py-2 text-sm text-content"
            :title="schedule.job"
          >
            {{ readableJobName(schedule.job) }}
          </p>
        </div>
      </div>
      <div class="flex justify-between gap-3 bg-surface-muted px-4 py-3 sm:px-6">
        <Button
          variant="danger-secondary"
          method="delete"
          :href="SchedulesDelete.url(schedule.id)"
        >
          Delete
        </Button>
        <Button
          variant="primary"
          :disabled="!form.expression || form.processing"
          @click="form.post(SchedulesPost.url())"
        >
          Save
        </Button>
      </div>
    </Card>
  </div>
</template>

<script setup>
import { computed } from "vue";
import { useForm } from '@inertiajs/vue3';
import Button from "@/Shared/Layout/Button.vue";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import SelectField from "@/Shared/Layout/Forms/SelectField.vue";
import { readableJobName } from "@/Functions/readableJobName";
import SchedulesDelete from "@/actions/Seatplus/Web/Http/Controllers/Configuration/Schedules/SchedulesDelete";
import SchedulesIndex from "@/actions/Seatplus/Web/Http/Controllers/Configuration/Schedules/SchedulesIndex";
import SchedulesPost from "@/actions/Seatplus/Web/Http/Controllers/Configuration/Schedules/SchedulesPost";

const props = defineProps({
    schedule: {
        type: Object,
        required: true
    },
    cron: {
        type: Object,
        required: true
    },
    activeSidebarElement: {
        type: String,
        required: true
    }
});

const form = useForm({
    expression: props.schedule.expression,
    job: props.schedule.job,
})

const isListed = computed(() => Object.values(props.cron).includes(props.schedule.expression))

const breadcrumbs = [{ name: 'Schedules', route: SchedulesIndex.url() }]
</script>
