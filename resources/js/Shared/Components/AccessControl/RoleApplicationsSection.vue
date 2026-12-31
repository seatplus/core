<template>
  <section class="rounded-lg bg-surface-raised p-4 shadow-sm dark:ring-1 dark:ring-line sm:p-6">
    <h2 class="text-base font-semibold text-content">
      {{ trans('web::access_control.sections.applications') }}
    </h2>

    <ul
      v-if="applicants.length"
      class="mt-3 divide-y divide-line"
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
          :is-inertia-button="false"
          @click="actions.approve(roleId, applicant.user_id)"
        >
          {{ trans('web::access_control.actions.approve') }}
        </Button>
        <Button
          button-size="small"
          :is-inertia-button="false"
          @click="actions.deny(roleId, applicant.user_id)"
        >
          {{ trans('web::access_control.actions.deny') }}
        </Button>
      </MemberRow>
    </ul>
    <p
      v-else
      class="mt-3 text-sm text-content-muted"
    >
      {{ trans('web::access_control.moderate.no_applications') }}
    </p>
  </section>
</template>

<script setup>
import Button from "@/Shared/Layout/Button.vue";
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
