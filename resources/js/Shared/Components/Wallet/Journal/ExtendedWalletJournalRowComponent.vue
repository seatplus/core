<template>
  <div class="space-y-4 divide-y divide-line sm:space-y-3">
    <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-start sm:border-t sm:border-line sm:pt-5">
      <div class="block text-sm font-medium text-content-muted sm:mt-px sm:pt-2">
        {{ trans('Description') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <p class="mt-2 text-sm whitespace-normal text-content-secondary">
          {{ entry.description }}
        </p>
      </div>
    </div>

    <div
      v-if="entry.reason"
      class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-start sm:border-t sm:border-line sm:pt-5"
    >
      <div class="block text-sm font-medium text-content-muted sm:mt-px sm:pt-2">
        {{ trans('Reason') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <p class="mt-2 text-sm whitespace-normal text-content-secondary">
          {{ entry.reason }}
        </p>
      </div>
    </div>

    <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-center sm:border-t sm:border-line sm:pt-5">
      <div class="block text-sm font-medium text-content-muted">
        {{ trans('Sender') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <EntityByIdBlock :id="entry.first_party_id" />
      </div>
    </div>
    <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-center sm:border-t sm:border-line sm:py-5">
      <div class="block text-sm font-medium text-content-muted">
        {{ trans('Receiver') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <EntityByIdBlock :id="entry.second_party_id" />
      </div>
    </div>
  </div>
</template>

<script setup>
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

defineProps({
    entry: {
        required: true,
        type: Object
    }
});
</script>
