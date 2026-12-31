<template>
  <div class="space-y-3">
    <PageHeader page-title="Reviews" />

    <p class="max-w-4xl text-sm leading-5 text-content-muted">
      Applications waiting for your decision. You only see applications currently at a stage your
      control group reviews.
    </p>

    <EmptyState
      v-if="pending.length === 0"
      :icon="InboxStackIcon"
      title="Nothing to review"
      description="No applications are waiting at a stage you handle."
    />

    <Card
      v-else
      as="ul"
      :padded="false"
      role="list"
      class="divide-y divide-line"
    >
      <ListRow
        v-for="row in pending"
        :key="row.application_id"
        class="flex-wrap gap-y-3"
      >
        <template #leading>
          <EveImage
            v-if="row.applicant.character_id"
            :object="{ character_id: row.applicant.character_id, name: '' }"
            :size="64"
            tailwind_class="h-10 w-10 rounded-full"
          />
        </template>
        <p class="font-semibold text-content wrap-break-word">
          {{ row.applicant.name ?? 'Unknown applicant' }}
          <span class="text-xs font-normal text-content-muted">
            {{ coverageLabel(row) }}
          </span>
        </p>
        <p class="wrap-break-word">
          [{{ row.corporation.ticker }}] {{ row.corporation.name }}
        </p>
        <template #trailing>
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
            >
              Review
            </Button>
          </div>
        </template>
      </ListRow>
    </Card>

    <div
      v-if="history.length"
      class="space-y-3 pt-6"
    >
      <SectionHeading description="Past decisions for the corporations you recruit for. Once an application is decided the applicant's character data is no longer accessible.">
        History
      </SectionHeading>
      <Card
        as="ul"
        :padded="false"
        role="list"
        class="divide-y divide-line"
      >
        <ListRow
          v-for="row in history"
          :key="row.application_id"
        >
          <template #leading>
            <EveImage
              v-if="row.applicant.character_id"
              :object="{ character_id: row.applicant.character_id, name: '' }"
              :size="64"
              tailwind_class="h-10 w-10 rounded-full"
            />
          </template>
          <p class="font-semibold text-content wrap-break-word">
            {{ row.applicant.name ?? 'Unknown applicant' }}
            <span class="text-xs font-normal text-content-muted">
              {{ coverageLabel(row) }}
            </span>
          </p>
          <p class="wrap-break-word">
            [{{ row.corporation.ticker }}] {{ row.corporation.name }}
          </p>
          <template #trailing>
            <Badge :variant="row.status === 'accepted' ? 'success' : 'neutral'">
              {{ readableEnum(row.status) }}
            </Badge>
          </template>
        </ListRow>
      </Card>
    </div>
  </div>
</template>

<script setup>
import { InboxStackIcon } from "@heroicons/vue/24/outline";
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import Badge from "@/Shared/Layout/Badge.vue";
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import ListRow from "@/Shared/Layout/ListRow.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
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
