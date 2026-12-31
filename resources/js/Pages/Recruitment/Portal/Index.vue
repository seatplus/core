<template>
  <div class="space-y-3">
    <PageHeader page-title="Job Portal" />

    <p class="max-w-4xl text-sm leading-5 text-content-muted">
      The following corporations are open for recruitment. A posting is either <strong class="font-medium text-content">single character</strong>
      &mdash; apply with one character and only that character must meet the SSO scope requirements &mdash;
      or <strong class="font-medium text-content">whole account</strong>, where every character on your account must meet them.
    </p>

    <div
      v-if="postings.length === 0"
      class="text-center py-12"
    >
      <BriefcaseIcon
        class="mx-auto h-12 w-12 text-content-subtle"
        aria-hidden="true"
      />
      <h2 class="mt-2 text-sm font-semibold text-content">
        No open job postings
      </h2>
      <p class="mt-1 text-sm text-content-muted">
        No corporation is currently recruiting. Check back later.
      </p>
    </div>

    <div
      v-else
      class="grid grid-cols-1 gap-4 sm:grid-cols-2"
    >
      <PostingCard
        v-for="posting in postings"
        :key="posting.corporation_id"
        :posting="posting"
        :characters="characters"
        :application="applicationFor(posting.corporation_id)"
        :post-application-url="postApplicationUrl"
      />
    </div>
  </div>
</template>

<script setup>
import PageHeader from "@/Shared/Layout/PageHeader.vue";
import { BriefcaseIcon } from "@heroicons/vue/24/outline";
import PostingCard from "./PostingCard.vue";

const props = defineProps({
  postings: {
    required: true,
    type: Array,
  },
  characters: {
    required: true,
    type: Array,
  },
  myApplications: {
    required: true,
    type: Array,
  },
  postApplicationUrl: {
    required: true,
    type: String,
  },
});

function applicationFor(corporationId) {
  return props.myApplications.find((application) => application.corporation.corporation_id === corporationId) ?? null;
}
</script>
