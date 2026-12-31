<template>
  <section
    aria-labelledby="static-data-heading"
    class="flex flex-col gap-4 border-b border-line px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6"
  >
    <div class="min-w-0 space-y-1 text-sm text-content-muted">
      <div class="flex flex-wrap items-center gap-2">
        <SectionHeading
          id="static-data-heading"
          :level="3"
          size="medium"
        >
          {{ trans('Static data') }}
        </SectionHeading>
        <Deferred
          v-if="lastImport"
          data="has_new_static_data"
        >
          <template #fallback>
            <span
              class="h-5 w-20 animate-pulse rounded-full bg-surface-strong"
              role="status"
            >
              <span class="sr-only">{{ trans('Checking for a new version…') }}</span>
            </span>
          </template>
          <template #rescue>
            <Badge>{{ trans('Could not check for a new version') }}</Badge>
          </template>
          <Badge :variant="hasNewStaticData ? 'accent' : 'success'">
            {{ hasNewStaticData ? trans('New static data available') : trans('Up to date') }}
          </Badge>
        </Deferred>
      </div>
      <p v-if="lastImport">
        <Time
          v-slot="{ text }"
          :key="lastImport.imported_at"
          :timestamp="lastImport.imported_at"
        >
          {{ trans('Imported :time, release of :date', { time: text, date: formatDate(lastImport.released_at) }) }}
        </Time>
      </p>
      <p v-else>
        {{ trans('Not imported yet') }}
      </p>
      <p
        v-if="lastFailure"
        class="break-words text-danger-content"
      >
        <Time
          v-slot="{ text }"
          :key="lastFailure.failed_at"
          :timestamp="lastFailure.failed_at"
        >
          {{ trans('Last import failed :time: :reason', { time: text, reason: lastFailure.reason }) }}
        </Time>
      </p>
    </div>
    <Button
      class="shrink-0"
      button-size="small"
      :variant="hasNewStaticData || !lastImport ? 'primary' : 'secondary'"
      :is-inertia-button="false"
      :disabled="isSubmitting || isImporting"
      @click="startImport"
    >
      {{ isImporting ? trans('Importing…') : trans('Import now') }}
    </Button>
  </section>
</template>

<script setup>
import { computed, ref, watch } from "vue";
import { Deferred, router, usePoll } from "@inertiajs/vue3";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import Time from "@/Shared/Time.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useTranslations } from "@/composables/useTranslations";
import StaticDataImport from "@/actions/Seatplus/Web/Http/Controllers/Configuration/Schedules/StaticDataImport";

const props = defineProps({
    staticData: {
        type: Object,
        required: true
    },
    hasNewStaticData: {
        type: Boolean,
        default: undefined
    }
});

const { trans } = useTranslations();
const { formatDate } = useLocaleFormat();
const isSubmitting = ref(false);
const isImporting = computed(() => props.staticData.is_importing);
const lastImport = computed(() => props.staticData.last_import);
const lastFailure = computed(() => props.staticData.last_failure);
const { start, stop } = usePoll(3000, { only: ['static_data'] }, { autoStart: isImporting.value, mode: 'rest' });

watch(isImporting, () => {
    if (isImporting.value) {
        start();
        return;
    }

    stop();
    // The job gives its lock back just before it stores a failure, so the result needs one more look.
    router.reload({ only: ['static_data', 'has_new_static_data'] });
});

// The answer about the previous import says nothing about this one.
watch(() => lastImport.value?.imported_at, () => router.replaceProp('has_new_static_data', undefined), { flush: 'sync' });

function startImport() {
    router.post(StaticDataImport.url(), {}, {
        preserveScroll: true,
        onStart: () => { isSubmitting.value = true; },
        onFinish: () => { isSubmitting.value = false; },
    });
}
</script>
