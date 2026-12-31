<template>
  <p
    v-if="http.processing"
    role="status"
    class="p-4 text-sm text-content-muted"
  >
    {{ trans('Loading…') }}
  </p>
  <Card
    v-for="message in messages"
    :key="message.timestamp"
    as="article"
    :padded="false"
    class="divide-y divide-line"
  >
    <div class="space-y-4 px-4 py-5 sm:px-6">
      <SectionHeading :level="3">
        {{ message.subject }}
      </SectionHeading>
      <dl class="grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-content-muted">
            {{ trans('From') }}
          </dt>
          <dd class="mt-1">
            <EntityByIdBlock
              :id="message.from.id"
              name-font-size="sm"
              :image-size="8"
            />
          </dd>
        </div>
        <div>
          <dt class="text-content-muted">
            {{ trans('Received') }}
          </dt>
          <dd class="mt-1 text-content">
            {{ formatEveTime(message.timestamp) }} - <Time :timestamp="message.timestamp" />
          </dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="text-content-muted">
            {{ trans('Recipients') }}
          </dt>
          <dd class="mt-1 flex flex-wrap gap-x-6 gap-y-2">
            <EntityByIdBlock
              v-for="recipient in message.recipients"
              :id="recipient.id"
              :key="recipient.id"
              name-font-size="sm"
              :image-size="8"
            />
          </dd>
        </div>
      </dl>
    </div>
    <!-- EveMailService strips every tag except <br>, so the text takes the colour set here. -->
    <!-- eslint-disable vue/no-v-html -->
    <div
      class="px-4 py-5 text-sm leading-6 text-content wrap-break-word sm:px-6"
      v-html="message.body"
    />
    <!-- eslint-enable vue/no-v-html -->
  </Card>
</template>

<script setup>
import Card from "@/Shared/Layout/Cards/Card.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import {onBeforeMount, ref} from "vue";
import { useHttp } from "@inertiajs/vue3";
import { getMail } from "@/actions/Seatplus/Web/Http/Controllers/Character/MailsController";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import Time from "@/Shared/Time.vue";
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useTranslations } from "@/composables/useTranslations";

const { formatEveTime } = useLocaleFormat()
const { trans } = useTranslations()

const props = defineProps({
    mailId: {
        type: Number,
        required: true
    }
});

const messages = ref([])

const http = useHttp({})

const fetchMails = async () => {
    try {
        messages.value.push(...await http.get(getMail.url(props.mailId)))
    } catch (error) {
        console.error(error)
    }
}

onBeforeMount(() => fetchMails())
</script>
