<template>
  <CardWithHeader as="section">
    <template #header>
      <SectionHeading size="medium">
        {{ trans('web::access_control.sections.applications') }}
      </SectionHeading>
    </template>

    <ul
      v-if="applicants.length"
      class="divide-y divide-line"
    >
      <MemberRow
        v-for="applicant in applicants"
        :key="applicant.user_id"
        :member="applicant"
        :badge="trans('web::access_control.status.pending')"
      >
        <Button
          variant="primary"
          button-size="small"
          @click="actions.approve(roleId, applicant.user_id)"
        >
          {{ trans('web::access_control.actions.approve') }}
        </Button>
        <Button
          button-size="small"
          @click="actions.deny(roleId, applicant.user_id)"
        >
          {{ trans('web::access_control.actions.deny') }}
        </Button>
      </MemberRow>
    </ul>
    <EmptyState
      v-else
      :title="trans('web::access_control.moderate.no_applications')"
    />
  </CardWithHeader>
</template>

<script setup>
import Button from "@/Shared/Layout/Button.vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import MemberRow from "./MemberRow.vue";
import { useRoleActions } from "@/composables/useRoleActions";
import { useTranslations } from "@/composables/useTranslations";

defineProps({
    roleId: {
        type: Number,
        required: true,
    },
    applicants: {
        type: Array,
        default: () => [],
    },
});

const actions = useRoleActions();
const { trans } = useTranslations();
</script>
