<template>
  <section
    aria-labelledby="activity-title"
    class="mt-8 xl:mt-10 divide-y divide-line"
  >
    <div
      v-if="withHeader"
      class="pb-4"
    >
      <SectionHeading id="activity-title">
        {{ trans('Activity Log') }}
      </SectionHeading>
    </div>
    <div class="pt-6">
      <div class="flow-root">
        <ul
          role="list"
          class="-mb-8"
        >
          <li
            v-for="(item, itemIdx) in activity"
            :key="item.key"
          >
            <div class="relative pb-8">
              <span
                v-if="itemIdx !== activity.length - 1"
                class="absolute top-5 left-5 -ml-px h-full w-0.5 bg-line"
                aria-hidden="true"
              />
              <div class="relative flex items-start gap-3">
                <template v-if="item.type === 'comment'">
                  <div class="relative">
                    <EveImage
                      :object="item.character"
                      :size="64"
                      tailwind_class="h-10 w-10 rounded-full bg-surface-strong ring-8 ring-surface flex items-center justify-center"
                    />

                    <span class="absolute -bottom-0.5 -right-1 bg-surface rounded-tl px-0.5 py-px">
                      <ChatBubbleBottomCenterTextIcon
                        class="h-5 w-5 text-content-muted"
                        aria-hidden="true"
                      />
                    </span>
                  </div>
                  <div class="min-w-0 flex-1">
                    <p class="text-sm font-medium text-content">
                      {{ item.character.name }}
                    </p>
                    <p class="mt-0.5 text-sm text-content-muted">
                      <Time
                        v-slot="{ text }"
                        :timestamp="item.created_at"
                      >
                        {{ trans('Commented :time', { time: text }) }}
                      </Time>
                    </p>
                    <p class="mt-2 text-sm text-content-secondary whitespace-pre-line wrap-anywhere">
                      {{ item.comment }}
                    </p>
                  </div>
                </template>
                <template v-else>
                  <div class="relative shrink-0 px-1">
                    <EveImage
                      :object="item.character"
                      :size="32"
                      tailwind_class="h-8 w-8 rounded-full bg-surface-strong ring-8 ring-surface flex items-center justify-center"
                    />
                  </div>
                  <div class="min-w-0 flex flex-wrap items-baseline gap-x-1.5 py-1.5 text-sm">
                    <p class="font-medium text-content">
                      {{ item.character.name }}
                    </p>
                    <p class="text-content-secondary">
                      {{ item.label }}
                    </p>
                    <Time
                      class="whitespace-nowrap text-content-muted"
                      :timestamp="item.created_at"
                    />
                  </div>
                </template>
              </div>
            </div>
          </li>
        </ul>
      </div>
      <form
        class="mt-6 flex gap-3"
        @submit.prevent="form.put(commentUrl, { onSuccess: () => form.reset('comment') })"
      >
        <div class="relative shrink-0 self-start">
          <EveImage
            :object="user.mainCharacter"
            :size="64"
            tailwind_class="h-10 w-10 rounded-full bg-surface-strong flex items-center justify-center ring-8 ring-surface"
          />

          <span class="absolute -bottom-0.5 -right-1 bg-surface rounded-tl px-0.5 py-px">
            <ChatBubbleBottomCenterTextIcon
              class="h-5 w-5 text-content-muted"
              aria-hidden="true"
            />
          </span>
        </div>
        <div class="min-w-0 flex-1">
          <TextareaField
            id="comment"
            v-model="form.comment"
            name="comment"
            :label="trans('web::recruitment.comment')"
            hide-label
            :placeholder="trans('Leave a comment')"
            :error="form.errors.comment"
          />
          <div class="mt-4 flex justify-end">
            <Button
              type="submit"
              :disabled="form.processing"
            >
              {{ trans('Comment') }}
            </Button>
          </div>
        </div>
      </form>
    </div>
  </section>
</template>

<script setup>
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import TextareaField from "@/Shared/Layout/Forms/TextareaField.vue";
import { ChatBubbleBottomCenterTextIcon } from '@heroicons/vue/20/solid'
import { computed } from "vue";
import Button from "@/Shared/Layout/Button.vue";
import EveImage from "@/Shared/EveImage.vue";
import Time from "@/Shared/Time.vue";
import { useForm, usePage } from "@inertiajs/vue3";
import { addComment } from "@/actions/Seatplus/Web/Http/Controllers/Recruitment/ApplicationsController";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    application: {
        required: true,
        type: Object
    },
    withHeader: {
        required: false,
        type: Boolean,
        default: true
    }
});

const form = useForm({
    comment: null
})

// The server does not order the entries.
const logEntries = computed(() => _.sortBy(props.application.log_entries, 'id'))

const finalDecision = computed(() => props.application.status === 'open'
    ? undefined
    : _.findLast(logEntries.value, { type: 'decision' }))

const decisionLabel = computed(() => props.application.status === 'accepted'
    ? trans('accepted the application')
    : trans('rejected the application'))

function itemsOf(entry) {
    const character = entry.causer?.main_character
        ?? { name: entry.causer ? trans('Unknown') : trans('Former user') }
    const items = []

    if (entry.comment) {
        items.push({
            key: `comment-${entry.id}`,
            type: 'comment',
            character,
            comment: entry.comment,
            created_at: entry.created_at
        })
    }

    if (entry.type === 'decision') {
        items.push({
            key: `decision-${entry.id}`,
            type: 'decision',
            character,
            label: entry === finalDecision.value ? decisionLabel.value : trans('approved step'),
            created_at: entry.created_at
        })
    }

    return items
}

const activity = computed(() => [
    {
        key: 'applied',
        type: 'decision',
        character: props.application.applicationable?.main_character ?? props.application.applicationable,
        label: trans('has applied'),
        created_at: props.application.created_at
    },
    ...logEntries.value.flatMap(itemsOf)
])

const user = usePage().props.user.data

const commentUrl = addComment.url(props.application.id)
</script>
