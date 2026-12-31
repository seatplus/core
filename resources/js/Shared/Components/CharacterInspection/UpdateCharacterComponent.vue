<template>
  <div class="sm:-mx-6">
    <LeftAlignedData>
      <template #title>
        {{ trans(':name last updated', { name: character.name }) }}{{ ' ' }}
      </template>
      <template #description>
        <div
          v-if="isUpdating"
          class="inline-flex items-center gap-1"
        >
          {{ trans('updating') }}
          <LoadingSpinner class="h-4 w-4 text-content-muted" />
        </div>
        <div
          v-else
          class="flex flex-wrap items-center gap-2"
        >
          <Time
            v-if="finishedAt"
            :timestamp="finishedAt"
          />
          <span v-else>{{ trans('Never') }}</span>
          <Button
            v-if="canUpdate"
            button-size="xs"
            @click="updateCharacter"
          >
            {{ trans('Update') }}
          </Button>
          <p
            v-if="hasFailed"
            role="alert"
            class="w-full font-normal text-danger-content"
          >
            {{ trans('The update could not be started.') }}
          </p>
        </div>
      </template>
    </LeftAlignedData>
  </div>
</template>

<script setup>
import LoadingSpinner from "@/Shared/Layout/LoadingSpinner.vue";
import LeftAlignedData from "@/Shared/Layout/DataDisplay/LeftAlignedData.vue";
import Button from "@/Shared/Layout/Button.vue";
import { computed, onBeforeUnmount, ref } from "vue";
import dayjs from "dayjs";
import Time from "@/Shared/Time.vue";
import { useHttp } from "@inertiajs/vue3";
import { getBatchUpdate, dispatchBatchUpdate } from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ApplicationsController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const POLL_INTERVAL = 15000;

const props = defineProps({
    character: {
        type: Object,
        required: true
    },
    applicationId: {
        type: [String, Number],
        required: true
    }
});

const urlParameters = { application_id: props.applicationId, character_id: props.character.character_id };

const http = useHttp({});
const finishedAt = ref(props.character.batch_update?.finished_at ?? null);
const isUpdating = ref(false);
const hasFailed = ref(false);
let interval = null;

const canUpdate = computed(() => ! finishedAt.value || dayjs(finishedAt.value).isBefore(dayjs().subtract(1, 'hour')));

function startUpdating() {
    isUpdating.value = true;
    interval = setInterval(poll, POLL_INTERVAL);
}

function stopUpdating() {
    clearInterval(interval);
    isUpdating.value = false;
}

async function poll() {
    const batchUpdate = await http.get(getBatchUpdate.url(urlParameters));

    // Until the job starts there is no row, or it still holds the end of the previous update.
    if (batchUpdate?.finished_at && batchUpdate.finished_at !== finishedAt.value) {
        finishedAt.value = batchUpdate.finished_at;
        stopUpdating();
    }
}

async function updateCharacter() {
    hasFailed.value = false;
    startUpdating();

    try {
        await http.post(dispatchBatchUpdate.url(urlParameters));
    } catch (error) {
        stopUpdating();
        hasFailed.value = true;

        throw error;
    }
}

// The scheduler or another recruiter may have started this update.
if (props.character.batch_update?.started_at && ! finishedAt.value) {
    startUpdating();
}

onBeforeUnmount(() => clearInterval(interval));
</script>
