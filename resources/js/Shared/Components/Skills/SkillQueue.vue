<template>
  <CardWithHeader>
    <template #header>
      <h3 class="text-lg leading-6 font-medium text-content">
        Skill Queue
      </h3>
    </template>

    <div
      v-if="isEmpty"
      class="text-center px-4 py-12 sm:px-6"
    >
      <BookOpenIcon
        class="mx-auto h-12 w-12 text-content-subtle"
        aria-hidden="true"
      />
      <h3 class="mt-2 text-sm font-semibold text-content">
        No skills in training.
      </h3>
      <p class="mt-1 text-sm text-content-muted">
        This character's skill queue is empty.
      </p>
    </div>

    <div
      v-else
      class="flow-root px-4 py-5 sm:px-6"
    >
      <ul class="-mb-8">
        <li
          v-for="(item, itemIdx) in queue"
          :key="item.id"
        >
          <div class="relative pb-8">
            <span
              v-if="(itemIdx !== queue.length - 1)"
              class="absolute top-4 left-4 -ml-px h-full w-0.5 bg-line"
              aria-hidden="true"
            />
            <div class="relative flex space-x-3">
              <div>
                <span class="bg-surface-strong h-8 w-8 rounded-full flex items-center justify-center ring-8 ring-surface-raised">
                  <BookOpenIcon
                    class="h-5 w-5 text-content-secondary"
                    aria-hidden="true"
                  />
                </span>
              </div>
              <div class="min-w-0 flex-1 pt-1.5 flex justify-between space-x-4">
                <p class="min-w-0 text-sm font-medium text-content">
                  {{ item.name }}
                </p>
                <div class="text-right text-sm whitespace-nowrap text-content-muted">
                  <Time
                    v-if="item.finish_date"
                    :timestamp="item.finish_date"
                  />
                  <span v-else>Unknown</span>
                </div>
              </div>
            </div>
          </div>
        </li>
      </ul>
    </div>
  </CardWithHeader>
</template>

<script setup>
import { computed } from "vue";
import { BookOpenIcon } from "@heroicons/vue/20/solid";
import Time from "@/Shared/Time.vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";

const props = defineProps({
    skillQueue: {
        type: Array,
        default: () => [],
    },
});

const queue = computed(() => _.chain(props.skillQueue)
    .map((item) => ({
        ...item,
        name: _.get(item, "type.name"),
    }))
    .sortBy(["queue_position"])
    .value());

const isEmpty = computed(() => queue.value.length === 0);
</script>
