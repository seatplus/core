<template>
  <CardWithHeader>
    <template #header>
      <EntityBlock :entity="corporation" />
    </template>

    <!-- Without scroll-region the list jumps to the top when the next page is merged. -->
    <div
      class="relative max-h-96 overflow-y-auto"
      scroll-region=""
    >
      <div class="hidden sm:grid grid-cols-12 z-10 sticky top-0 border-t border-b border-line bg-surface-muted text-sm font-medium text-content-muted">
        <div class="px-3 py-1 col-span-3">
          {{ trans('Name') }}
        </div>
        <div class="px-3 py-1 col-span-3">
          {{ trans('Last Location') }}
        </div>
        <div class="px-3 py-1 col-span-2">
          {{ trans('Ship') }}
        </div>
        <div class="px-3 py-1 col-span-2">
          {{ trans('Joined') }}
        </div>
        <div class="px-3 py-1 col-span-2">
          {{ trans('Last Login') }}
        </div>
      </div>

      <InfiniteScroll
        :data="scrollKey"
        :items-element="`#${scrollBodyId}`"
        preserve-url
      >
        <ul
          :id="scrollBodyId"
          class="relative z-0"
        >
          <MemberTrackingListElementForSmallDevices
            v-for="(member, index) in members"
            :key="`mobile-${member.character_id}`"
            :member="member"
            :even="index % 2"
          />
          <MemberTrackingListElement
            v-for="(member, index) in members"
            :key="member.character_id"
            :member="member"
            :even="index % 2"
          />
        </ul>

        <template #loading>
          <div class="relative block w-full py-6 text-center">
            <LoadingSpinner class="mx-auto h-8 w-8 text-content-subtle" />
            <span class="mt-2 block text-sm font-medium text-content-muted">
              {{ trans('loading more members…') }}
            </span>
          </div>
        </template>
      </InfiniteScroll>
    </div>
  </CardWithHeader>
</template>

<script setup>
import { computed } from "vue";
import { InfiniteScroll, usePage } from "@inertiajs/vue3";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import LoadingSpinner from "@/Shared/Layout/LoadingSpinner.vue";
import EntityBlock from "@/Shared/Layout/Eve/EntityBlock.vue";
import MemberTrackingListElement from "./MemberTrackingListElement.vue";
import MemberTrackingListElementForSmallDevices from "./MemberTrackingListElementForSmallDevices.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    corporation: {
        required: true,
        type: Object
    },
});

const page = usePage();

const scrollKey = computed(() => `members_${props.corporation.corporation_id}`)

const scrollBodyId = computed(() => `members-body-${props.corporation.corporation_id}`)

const members = computed(() => page.props[scrollKey.value]?.data ?? [])
</script>
