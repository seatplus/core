<template>
  <ListRow
    button
    class="px-6 py-5"
    :aria-disabled="! canDispatch"
    @click="dispatchJob"
  >
    <template #leading>
      <EveImage
        :object="entry"
        :size="256"
        class="shrink-0"
        tailwind_class="h-10 w-10 rounded-full"
      />
    </template>
    <span class="block truncate font-medium text-content">{{ entry.name }}</span>
    <span
      class="block truncate"
      aria-live="polite"
    >{{ statusText }}</span>
    <Time
      v-if="time && status !== 'ready'"
      class="block truncate"
      :timestamp="time"
    />
    <template #trailing>
      <PlayIcon
        v-if="status === 'ready'"
        class="h-8 w-8 shrink-0 text-content-subtle"
        aria-hidden="true"
      />
      <ArrowPathIcon
        v-else-if="status === 'pending'"
        class="h-8 w-8 shrink-0 text-warning-icon animate-spin"
        aria-hidden="true"
      />
      <span
        v-else-if="status === 'finished'"
        class="shrink-0"
        data-test="job-finished"
      >
        <CheckCircleIcon class="h-8 w-8 text-success-icon" />
      </span>
      <XCircleIcon
        v-else-if="status === 'failures'"
        class="h-8 w-8 shrink-0 text-danger-icon"
        aria-hidden="true"
      />
    </template>
  </ListRow>
</template>

<script setup>
import ListRow from "@/Shared/Layout/ListRow.vue";
import EveImage from "@/Shared/EveImage.vue"
import Time from "@/Shared/Time.vue";
import { PlayIcon, ArrowPathIcon, CheckCircleIcon, XCircleIcon} from "@heroicons/vue/24/outline"
import { computed, onBeforeMount, onUnmounted, ref, watch } from "vue";
import { useHttp, usePage } from "@inertiajs/vue3";
import { getBatchStatus, dispatch } from "@/actions/Seatplus/Web/Http/Controllers/Queue/DispatchJobController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    entry: {
        type: Object,
        required: true
    }
});

const statusRequest = useHttp({});
const dispatchRequest = useHttp({});

const status = ref(_.get(props.entry, 'batch.state'))
const batch_id = ref(_.get(props.entry, 'batch.batch_id'))
const updateStatus = ref()
const dispatch_transfer_object = computed(() => usePage().props.dispatchTransferObject)
const time = computed(() => _.get(props.entry, 'batch.time'))
const canDispatch = computed(() => status.value === 'ready' && ! dispatchRequest.processing)
const statusText = computed(() => ({
    ready: trans('job can be dispatched'),
    pending: trans('update is running'),
    finished: trans('update finished'),
    failures: trans('update failed'),
})[status.value] ?? trans('status unknown'))

async function getStatus() {
    const result = await statusRequest.get(getBatchStatus.url(batch_id.value))
    status.value = result.state
}

onBeforeMount(() => {
    if(batch_id.value)
        getStatus()
})

watch(status, (newValue, oldValue) => {
    if(newValue === 'pending')
        updateStatus.value = setInterval(getStatus,1000);
    if(oldValue === 'pending')
        clearInterval(updateStatus.value)
}, { immediate: true })

onUnmounted(() => {
    if (updateStatus.value)
        clearInterval(updateStatus.value)
})

const dispatchJob = async () => {
    if (! canDispatch.value) {
        return
    }

    try {
        const batchId = await dispatchRequest.transform(() => ({
            character_id: props.entry.character_id,
            corporation_id: props.entry.corporation_id,
            dispatch_transfer_object: dispatch_transfer_object.value,
        })).post(dispatch.url())

        // A validation error resolves without a response.
        if (! batchId) {
            return
        }

        batch_id.value = batchId
        status.value = 'pending'
        getStatus()
    } catch (error) {
        console.error(error)
    }
}
</script>
