<template>
  <div class="flex flex-col gap-4 rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
    <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-2">
      <div class="flex min-w-0 items-center gap-3">
        <EveImage
          :object="{ corporation_id: posting.corporation.corporation_id, name: '' }"
          :size="64"
          tailwind_class="h-10 w-10 rounded"
        />
        <div class="min-w-0">
          <h2 class="text-base font-semibold text-content wrap-break-word">
            [{{ posting.corporation.ticker }}] {{ posting.corporation.name }}
          </h2>
          <p
            v-if="posting.corporation.alliance"
            class="text-sm text-content-muted"
          >
            {{ posting.corporation.alliance.name }}
          </p>
        </div>
      </div>
      <Badge :variant="isUserType ? 'accent' : 'neutral'">
        {{ isUserType ? 'Whole account' : 'Single character' }}
      </Badge>
    </div>

    <div v-if="posting.stages.length > 0">
      <p class="text-xs font-medium text-content-muted uppercase tracking-wide">
        Review process
      </p>
      <ol class="mt-1 flex flex-wrap gap-1.5">
        <li
          v-for="stage in posting.stages"
          :key="stage.position"
          class="inline-flex items-center rounded bg-surface-muted px-2 py-0.5 text-xs text-content-secondary"
        >
          {{ stage.position + 1 }}. {{ stage.label }}
        </li>
      </ol>
    </div>

    <div class="mt-auto pt-2">
      <template v-if="application">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <Badge :variant="statusVariant">
            {{ statusLabel }}
          </Badge>
          <span
            v-if="application.status === 'open' && application.total_stages > 0"
            class="text-xs text-content-secondary"
          >
            Stage {{ application.current_position + 1 }} of {{ application.total_stages }}: {{ application.current_stage }}
          </span>
        </div>

        <p
          v-if="application.covered_characters && application.covered_characters.length"
          class="mt-2 text-xs text-content-muted"
        >
          Applying with: {{ application.covered_characters.join(', ') }}
        </p>

        <div
          v-if="application.status === 'open' && application.total_stages > 0"
          class="mt-2 h-1.5 w-full rounded-full bg-surface-strong"
        >
          <div
            class="h-1.5 rounded-full bg-accent-solid"
            :style="{ width: progressPercent + '%' }"
          />
        </div>

        <ol
          v-if="application.timeline.length > 0"
          class="mt-3 space-y-2 border-t border-line pt-3"
        >
          <li
            v-for="(entry, index) in application.timeline"
            :key="index"
            class="flex items-start gap-2 text-sm"
          >
            <CheckCircleIcon
              v-if="entry.decision === 'accepted'"
              class="mt-0.5 h-4 w-4 shrink-0 text-success-icon"
              aria-hidden="true"
            />
            <XCircleIcon
              v-else
              class="mt-0.5 h-4 w-4 shrink-0 text-danger-icon"
              aria-hidden="true"
            />
            <div class="flex min-w-0 grow flex-wrap items-baseline justify-between gap-x-4">
              <p class="text-content-muted">
                <span class="font-medium text-content">{{ entry.stage_label }}</span>
                {{ entry.decision === 'accepted' ? 'passed' : 'rejected' }} by {{ entry.reviewer }}
              </p>
              <span class="text-xs text-content-muted tabular-nums">{{ entry.at }}</span>
            </div>
          </li>
        </ol>

        <button
          v-if="application.status === 'open' && application.can_withdraw"
          type="button"
          :disabled="withdrawForm.processing"
          class="mt-3 cursor-pointer rounded-sm text-sm font-medium text-danger-content enabled:hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:opacity-50"
          @click="withdraw"
        >
          Withdraw application
        </button>
        <p
          v-else-if="application.status === 'open'"
          class="mt-3 text-sm text-content-muted"
        >
          {{ trans('web::recruitment.withdraw_locked') }}
        </p>
      </template>

      <form
        v-else
        class="space-y-4"
        @submit.prevent="submit"
      >
        <fieldset
          v-if="!isUserType"
          class="space-y-2"
        >
          <legend class="mb-2 text-sm font-medium text-content">
            Select the character(s) to apply with
          </legend>
          <label
            v-for="character in characters"
            :key="character.character_id"
            class="flex items-center gap-2 text-sm text-content-secondary"
          >
            <input
              v-model="form.character_ids"
              type="checkbox"
              :value="character.character_id"
              class="rounded border-line-strong bg-surface-raised text-accent-solid checked:border-transparent checked:bg-accent-solid focus:ring-focus focus:ring-offset-surface-raised"
            >
            {{ character.name }}
          </label>
        </fieldset>

        <Button
          type="submit"
          variant="primary"
          :is-inertia-button="false"
          :disabled="form.processing || (!isUserType && form.character_ids.length === 0)"
        >
          {{ form.processing ? 'Applying…' : 'Apply' }}
        </Button>
      </form>
    </div>
  </div>
</template>

<script setup>
import { useForm } from "@inertiajs/vue3";
import { CheckCircleIcon, XCircleIcon } from "@heroicons/vue/24/solid";
import { computed } from "vue";
import EveImage from "@/Shared/EveImage.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
  posting: {
    required: true,
    type: Object,
  },
  characters: {
    required: true,
    type: Array,
  },
  application: {
    required: false,
    type: Object,
    default: null,
  },
  postApplicationUrl: {
    required: true,
    type: String,
  },
});

const { trans } = useTranslations();

const isUserType = computed(() => props.posting.type === 'user');

const statusLabel = computed(() => ({
  open: "Under review",
  accepted: "Accepted",
  rejected: "Not selected",
}[props.application?.status] ?? props.application?.status));

const statusVariant = computed(() => ({
  open: "warning",
  accepted: "success",
}[props.application?.status] ?? "neutral"));

const progressPercent = computed(() => {
  if (!props.application?.total_stages) {
    return 0;
  }

  return Math.min(100, Math.round((props.application.current_position / props.application.total_stages) * 100));
});

const form = useForm({
  corporation_id: props.posting.corporation_id,
  // Empty for whole-account postings; the selected subset for single-character postings.
  character_ids: [],
});

function submit() {
  form.post(props.postApplicationUrl, {
    preserveScroll: true,
  });
}

const withdrawForm = useForm({});

function withdraw() {
  withdrawForm.delete(props.application.withdraw_url, {
    preserveScroll: true,
  });
}
</script>
