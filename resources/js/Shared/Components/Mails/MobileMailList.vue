<template>
  <DeferredContent data="mailHeaders">
    <InfiniteScroll
      data="mailHeaders"
      items-element="#mobile-mail-list"
      preserve-url
    >
      <Card
        id="mobile-mail-list"
        as="ul"
        :padded="false"
        class="divide-y divide-line"
      >
        <Disclosure
          v-for="mail in mailHeaders"
          :key="mail.id"
          v-slot="{open}"
          as="li"
        >
          <DisclosureButton
            class="flex w-full cursor-pointer gap-3 px-4 py-3 text-left text-sm transition-colors duration-150 ease-in-out focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus"
            :class="open ? 'bg-accent-soft' : 'hover:bg-surface-muted'"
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
                  :tailwind-class="open ? 'truncate font-semibold text-accent-soft-content' : 'truncate font-semibold text-content'"
                />
                <Time
                  :timestamp="mail.timestamp"
                  class="shrink-0 text-xs"
                  :class="open ? 'text-accent-soft-content' : 'text-content-muted'"
                />
              </div>
              <p
                class="wrap-break-word"
                :class="open ? 'text-accent-soft-content' : 'text-content-secondary'"
              >
                {{ mail.subject }}
              </p>
            </div>
            <ChevronDownIcon
              class="h-5 w-5 shrink-0 transition-transform duration-150"
              :class="open ? 'rotate-180 text-accent-soft-icon' : 'text-content-subtle'"
              aria-hidden="true"
            />
          </DisclosureButton>
          <DisclosurePanel class="space-y-2 bg-surface-muted p-2 sm:p-4">
            <MailRepresentation
              v-if="open"
              :key="mail.id"
              :mail-id="mail.id"
            />
          </DisclosurePanel>
        </Disclosure>
      </Card>
    </InfiniteScroll>

    <EmptyState
      v-if="! mailHeaders.length"
      :title="trans('No mails')"
    />
  </DeferredContent>
</template>

<script setup>
import Card from "@/Shared/Layout/Cards/Card.vue";
import EmptyState from "@/Shared/Layout/EmptyState.vue";
import DeferredContent from "@/Shared/Components/DeferredContent.vue";
import MailRepresentation from "./MailRepresentation.vue";
import EveImage from "@/Shared/EveImage.vue"
import Time from "@/Shared/Time.vue";
import ResolveIdToName from "../../ResolveIdToName.vue";
import { InfiniteScroll, usePage } from "@inertiajs/vue3";
import { computed } from "vue";
import { ChevronDownIcon } from "@heroicons/vue/20/solid";
import {Disclosure, DisclosureButton, DisclosurePanel} from "@headlessui/vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const page = usePage()

const mailHeaders = computed(() => page.props.mailHeaders?.data ?? [])
</script>
