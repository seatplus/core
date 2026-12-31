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
        <li
          v-for="mail in mails"
          :key="mail.id"
        >
          <button
            type="button"
            class="flex w-full cursor-pointer gap-3 px-6 py-4 text-left text-sm transition-colors duration-150 ease-in-out focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus"
            :class="mail.current ? 'bg-accent-soft' : 'hover:bg-surface-muted'"
            :aria-current="mail.current ? 'true' : undefined"
            @click="emitSelection(mail.id)"
          >
            <EveImage
              :object="{character_id: mail.from}"
              tailwind_class="h-6 w-6 rounded-full"
              class="shrink-0"
            />
            <div class="min-w-0 flex-1 space-y-1">
              <div class="flex items-baseline justify-between gap-3">
                <ResolveIdToName
                  :id="mail.from"
                  class="min-w-0"
                  :tailwind-class="mail.current ? 'truncate font-semibold text-accent-soft-content' : 'truncate font-semibold text-content'"
                />
                <Time
                  :timestamp="mail.timestamp"
                  class="shrink-0 text-xs"
                  :class="mail.current ? 'text-accent-soft-content' : 'text-content-muted'"
                />
              </div>
              <p
                class="wrap-break-word"
                :class="mail.current ? 'text-accent-soft-content' : 'text-content-secondary'"
              >
                {{ mail.subject }}
              </p>
            </div>
          </button>
        </li>
      </ul>
    </InfiniteScroll>

    <p
      v-if="! mails.length"
      class="px-6 py-4 text-sm text-content-muted"
    >
      No mails
    </p>
  </div>
</template>

<script setup>
import { InfiniteScroll, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import EveImage from "@/Shared/EveImage.vue"
import Time from "@/Shared/Time.vue";
import ResolveIdToName from "../../ResolveIdToName.vue";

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
