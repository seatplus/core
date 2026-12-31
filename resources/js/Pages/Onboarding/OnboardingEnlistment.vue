<template>
  <OnboardingPanel :title="trans('Job Postings')">
    <template #description>
      <p>
        {{ trans('The following corporations are open for new recruits. With a character posting you apply with single characters, and only these need the required SSO scopes.') }}
      </p>
      <p>
        {{ trans('With a user posting your whole account applies, and every character on it needs the required SSO scopes.') }}
      </p>
    </template>

    <div
      v-if="enlistments.length > 0"
      class="grid grid-cols-1 gap-4 sm:grid-cols-2"
    >
      <Enlistment
        v-for="enlistment in enlistments"
        :key="enlistment.corporation_id"
        :enlistment="enlistment"
      />
    </div>
    <EmptyState
      v-else
      :title="trans('There are no open job postings.')"
    />

    <template #footer>
      <slot />
    </template>
  </OnboardingPanel>
</template>

<script setup>
import Enlistment from "@/Pages/Dashboard/Enlistment.vue";
import OnboardingPanel from "@/Pages/Onboarding/OnboardingPanel.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

defineProps({
    enlistments: {
        type: Array,
        required: true,
    },
});
</script>
