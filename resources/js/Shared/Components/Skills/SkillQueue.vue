<template>
  <CardWithHeader>
    <template #header>
      <SectionHeading :level="3">
        {{ trans('Skill Queue') }}
      </SectionHeading>
    </template>

    <EmptyState
      v-if="isEmpty"
      :icon="BookOpenIcon"
      :level="3"
      :title="trans('No skills in training.')"
      :description="trans('This character\'s skill queue is empty.')"
    />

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
                  <span v-else>{{ trans('Unknown') }}</span>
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
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import { computed } from "vue";
import { BookOpenIcon } from "@heroicons/vue/20/solid";
import Time from "@/Shared/Time.vue";
import CardWithHeader from "@/Shared/Layout/Cards/CardWithHeader.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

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
