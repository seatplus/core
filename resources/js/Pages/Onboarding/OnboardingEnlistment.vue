<template>
  <OnboardingPanel title="Job Postings">
    <template #description>
      <p>
        The following corporations are open for new recruits. With a character posting you apply with single characters, and only these need the required SSO scopes.
      </p>
      <p>
        With a user posting your whole account applies, and every character on it needs the required SSO scopes.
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
    <p
      v-else
      class="text-sm text-content-muted"
    >
      There are no open job postings.
    </p>

    <template #footer>
      <slot />
    </template>
  </OnboardingPanel>
</template>

<script setup>
import Enlistment from "@/Pages/Dashboard/Enlistment.vue";
import OnboardingPanel from "@/Pages/Onboarding/OnboardingPanel.vue";

defineProps({
    enlistments: {
        type: Array,
        required: true,
    },
});
</script>
