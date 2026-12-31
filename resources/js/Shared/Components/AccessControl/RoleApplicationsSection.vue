<template>
  <Card as="section">
    <SectionHeading size="medium">
      {{ trans('web::access_control.sections.applications') }}
    </SectionHeading>

    <ul
      v-if="applicants.length"
      class="-mx-4 mt-4 -mb-4 divide-y divide-line border-t border-line sm:-mx-6 sm:-mb-6"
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
      class="-mb-4 sm:-mb-6"
      :title="trans('web::access_control.moderate.no_applications')"
    />
  </Card>
</template>

<script setup>
import Button from "@/Shared/Layout/Button.vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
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
