<template>
  <div class="space-y-3">
    <PageHeader :page-title="trans('Job Portal')" />

    <p class="max-w-4xl text-sm leading-5 text-content-muted">
      {{ trans('The following corporations are open for recruitment. A posting is either single character — apply with one character and only that character must meet the SSO scope requirements — or whole account, where every character on your account must meet them.') }}
    </p>

    <EmptyState
      v-if="postings.length === 0"
      :icon="BriefcaseIcon"
      :title="trans('No open job postings')"
      :description="trans('No corporation is currently recruiting. Check back later.')"
    />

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
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import { BriefcaseIcon } from "@heroicons/vue/24/outline";
import PostingCard from "./PostingCard.vue";
import { useTranslations } from "@/composables/useTranslations";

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

const { trans } = useTranslations();

function applicationFor(corporationId) {
  return props.myApplications.find((application) => application.corporation.corporation_id === corporationId) ?? null;
}
</script>
