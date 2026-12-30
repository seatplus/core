<template>
  <div
    v-for="message in messages"
    :key="message.timestamp"
    class="bg-white shadow-sm overflow-hidden sm:rounded-lg"
  >
    <div class="px-4 py-5 sm:px-6">
      <h3 class="text-lg leading-6 font-medium text-gray-900">
        {{ message.subject }}
      </h3>
    </div>
    <div class="border-t border-gray-200 px-4 py-5 sm:px-6">
      <dl class="grid grid-cols-1 gap-x-4 gap-y-8 sm:grid-cols-2">
        <div class="sm:col-span-1">
          <dt class="text-sm font-medium text-gray-500">
            From
          </dt>
          <dd class="mt-1 text-sm text-gray-900">
            <EntityByIdBlock
              :id="message.from.id"
              name-font-size="md"
              :image-size="8"
            />
          </dd>
        </div>
        <div class="sm:col-span-1">
          <dt class="text-sm font-medium text-gray-500">
            Received
          </dt>
          <dd class="mt-1 text-sm text-gray-900">
            {{ new Date(message.timestamp).toLocaleString('en-GB', { timeZone: 'UTC' }) }} - <Time :timestamp="message.timestamp" />
          </dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="text-sm font-medium text-gray-500">
            Recipients
          </dt>
          <dd class="mt-1 text-sm text-gray-900">
            <div class="grid grid-cols-4 gap-1">
              <EntityByIdBlock
                v-for="recipient in message.recipients"
                :id="recipient.id"
                :key="recipient.id"
                name-font-size="md"
                :image-size="8"
              />
            </div>
          </dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="text-sm font-medium text-gray-500">
            Message
          </dt>
          <!-- eslint-disable vue/no-v-html -- mail body is server-rendered EVE mail HTML -->
          <dd
            class="mt-1 text-sm text-gray-900"
            v-html="message.body"
          />
          <!-- eslint-enable vue/no-v-html -->
        </div>
      </dl>
    </div>
  </div>
</template>

<script setup>
import {onBeforeMount, ref} from "vue";
import { useHttp } from "@inertiajs/vue3";
import { getMail } from "@/actions/Seatplus/Web/Http/Controllers/Character/MailsController";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import Time from "@/Shared/Time.vue";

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

<style scoped>

</style>