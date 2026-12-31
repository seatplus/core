<template>
  <div class="space-y-3">
    <PageHeader page-title="Reviews" />

    <p class="max-w-4xl text-sm leading-5 text-content-muted">
      Applications waiting for your decision. You only see applications currently at a stage your
      control group reviews.
    </p>

    <div
      v-if="pending.length === 0"
      class="text-center py-12"
    >
      <InboxStackIcon
        class="mx-auto h-12 w-12 text-content-subtle"
        aria-hidden="true"
      />
      <h2 class="mt-2 text-sm font-semibold text-content">
        Nothing to review
      </h2>
      <p class="mt-1 text-sm text-content-muted">
        No applications are waiting at a stage you handle.
      </p>
    </div>

    <ul
      v-else
      role="list"
      class="divide-y divide-line overflow-hidden rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line"
    >
      <li
        v-for="row in pending"
        :key="row.application_id"
        class="flex flex-wrap items-center gap-x-4 gap-y-3 p-4 sm:px-6"
      >
        <EveImage
          v-if="row.applicant.character_id"
          :object="{ character_id: row.applicant.character_id, name: '' }"
          :size="64"
          tailwind_class="h-10 w-10 rounded-full"
        />
        <div class="min-w-0 flex-1">
          <p class="text-sm font-semibold text-content wrap-break-word">
            {{ row.applicant.name ?? 'Unknown applicant' }}
            <span class="text-xs font-normal text-content-muted">
              {{ coverageLabel(row) }}
            </span>
          </p>
          <p class="text-sm text-content-muted wrap-break-word">
            [{{ row.corporation.ticker }}] {{ row.corporation.name }}
          </p>
        </div>
        <div class="flex w-full items-center justify-between gap-4 sm:w-auto">
          <Badge
            variant="accent"
            class="whitespace-normal!"
          >
            Stage {{ row.stage.position + 1 }} of {{ row.total_stages }}: {{ row.stage.label }}
          </Badge>
          <Button
            as="a"
            :href="row.review_url"
            button-size="small"
            class="hover:bg-surface-muted"
          >
            Review
          </Button>
        </div>
      </li>
    </ul>

    <div
      v-if="history.length"
      class="space-y-3 pt-6"
    >
      <div>
        <h2 class="text-lg leading-6 font-medium text-content">
          History
        </h2>
        <p class="mt-1 max-w-4xl text-sm text-content-muted">
          Past decisions for the corporations you recruit for. Once an application is decided the
          applicant's character data is no longer accessible.
        </p>
      </div>
      <ul
        role="list"
        class="divide-y divide-line overflow-hidden rounded-lg bg-surface-raised shadow-sm dark:ring-1 dark:ring-line"
      >
        <li
          v-for="row in history"
          :key="row.application_id"
          class="flex items-center gap-4 p-4 sm:px-6"
        >
          <EveImage
            v-if="row.applicant.character_id"
            :object="{ character_id: row.applicant.character_id, name: '' }"
            :size="64"
            tailwind_class="h-10 w-10 rounded-full"
          />
          <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-content wrap-break-word">
              {{ row.applicant.name ?? 'Unknown applicant' }}
              <span class="text-xs font-normal text-content-muted">
                {{ coverageLabel(row) }}
              </span>
            </p>
            <p class="text-sm text-content-muted wrap-break-word">
              [{{ row.corporation.ticker }}] {{ row.corporation.name }}
            </p>
          </div>
          <Badge :variant="row.status === 'accepted' ? 'success' : 'neutral'">
            {{ readableEnum(row.status) }}
          </Badge>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup>
import { InboxStackIcon } from "@heroicons/vue/24/outline";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import EveImage from "@/Shared/EveImage.vue";
import { readableEnum } from "@/Functions/readableEnum";

defineProps({
  pending: {
    required: true,
    type: Array,
  },
  history: {
    required: true,
    type: Array,
  },
});

function coverageLabel(row) {
  if (row.applicant.is_user) {
    return 'account-wide';
  }

  return row.covered_count > 1 ? `${row.covered_count} characters` : 'single character';
}
</script>
