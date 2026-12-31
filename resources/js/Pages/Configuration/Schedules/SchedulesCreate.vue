<template>
  <div class="space-y-6">
    <PageHeader
      :page-title="trans('Create Schedule')"
      :breadcrumbs="breadcrumbs"
    />

    <Card :padded="false">
      <div class="grid grid-cols-1 gap-5 p-4 sm:grid-cols-2 sm:p-6">
        <SelectField
          id="expression"
          v-model="form.expression"
          :label="trans('Schedule')"
          :placeholder="trans('Select your option')"
          :error="form.errors.expression"
        >
          <option
            v-for="(cronExpression, description) in cron"
            :key="cronExpression"
            :value="cronExpression"
          >
            {{ intervalLabel(description) }}
          </option>
        </SelectField>
        <SelectField
          id="job"
          v-model="form.job"
          :label="trans('Job')"
          :placeholder="trans('Select your option')"
          :error="form.errors.job"
        >
          <option
            v-for="jobName in jobs"
            :key="jobName"
            :value="jobName"
            :title="jobName"
          >
            {{ readableJobName(jobName) }}
          </option>
        </SelectField>
      </div>
      <div class="bg-surface-muted px-4 py-3 text-right sm:px-6">
        <Button
          variant="primary"
          :disabled="!form.expression || !form.job || form.processing"
          @click="form.post(SchedulesPost.url())"
        >
          {{ trans('Save') }}
        </Button>
      </div>
    </Card>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Card from "@/Shared/Layout/Cards/Card.vue";
import SelectField from "@/Shared/Layout/Forms/SelectField.vue";
import { useIntervalLabel } from "@/composables/useIntervalLabel";
import { useTranslations } from "@/composables/useTranslations";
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

const { trans } = useTranslations()
const intervalLabel = useIntervalLabel()

const form = useForm({
    expression: '',
    job: '',
})

const breadcrumbs = computed(() => [{ name: trans('Schedules'), route: SchedulesIndex.url() }])
</script>
