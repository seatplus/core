<template>
  <!-- scroll-region: Inertia keeps the scroll position when the next page is merged in. -->
  <div
    class="absolute inset-0 overflow-y-auto bg-surface-raised"
    scroll-region=""
  >
    <InfiniteScroll
      data="mailHeaders"
      items-element="#desktop-mail-list"
      preserve-url
    >
      <ul
        id="desktop-mail-list"
        class="divide-y divide-line"
      >
        <ListRow
          v-for="mail in mails"
          :key="mail.id"
          button
          :aria-current="mail.current ? 'true' : undefined"
          @click="emitSelection(mail.id)"
        >
          <template #leading>
            <EveImage
              :object="{character_id: mail.from}"
              tailwind_class="h-6 w-6 rounded-full"
              class="shrink-0 self-start"
            />
          </template>
          <span class="flex items-baseline justify-between gap-3">
            <ResolveIdToName
              :id="mail.from"
              class="min-w-0"
              :tailwind-class="mail.current ? 'truncate font-semibold text-accent-soft-content' : 'truncate font-semibold text-content'"
            />
            <Time
              :timestamp="mail.timestamp"
              class="shrink-0 text-xs"
              :class="{ 'text-accent-soft-content': mail.current }"
            />
          </span>
          <span
            class="mt-1 block wrap-break-word"
            :class="mail.current ? 'text-accent-soft-content' : 'text-content-secondary'"
          >
            {{ mail.subject }}
          </span>
        </ListRow>
      </ul>
    </InfiniteScroll>

    <EmptyState
      v-if="! mails.length"
      :title="trans('No mails')"
    />
  </div>
</template>

<script setup>
import { InfiniteScroll, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import EveImage from "@/Shared/EveImage.vue"
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import ListRow from "@/Shared/Layout/ListRow.vue";
import Time from "@/Shared/Time.vue";
import ResolveIdToName from "../../ResolveIdToName.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    selectedId: {
        type: Number,
        required: false,
        default: null
    },
});

const emit = defineEmits(['update:selectedId']);

const page = usePage()

const emitSelection = (selectedId) => emit('update:selectedId', selectedId)

// Mail headers arrive as the page scroll prop; flag the selected one.
const mails = computed(() => _.map(page.props.mailHeaders?.data ?? [], result => ({
    ...result,
    current: _.isEqual(props.selectedId, result.id),
})))
</script>
