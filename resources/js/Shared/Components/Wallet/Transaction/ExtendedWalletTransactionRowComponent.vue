<template>
  <div class="space-y-4 divide-y divide-line sm:space-y-3">
    <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-start sm:border-t sm:border-line sm:pt-5">
      <div class="block text-sm font-medium text-content-muted sm:mt-px sm:pt-2">
        {{ trans('Unit Price') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <p class="mt-2 text-sm whitespace-normal text-content-secondary">
          {{ formatNumber(entry.unit_price) }}
        </p>
      </div>
    </div>

    <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-start sm:border-t sm:border-line sm:pt-5">
      <div class="block text-sm font-medium text-content-muted sm:mt-px sm:pt-2">
        {{ trans('Quantity') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <p class="mt-2 text-sm whitespace-normal text-content-secondary">
          {{ formatNumber(entry.quantity) }}
        </p>
      </div>
    </div>

    <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-start sm:border-t sm:border-line sm:pt-5">
      <div class="block text-sm font-medium text-content-muted sm:mt-px sm:pt-2">
        {{ trans('Is personal') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <p class="mt-2 text-sm whitespace-normal text-content-secondary">
          {{ entry.is_personal ? trans('true') : trans('false') }}
        </p>
      </div>
    </div>

    <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-center sm:border-t sm:border-line sm:pt-5">
      <div class="block text-sm font-medium text-content-muted">
        {{ trans('Location') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <div
          v-if="entry.location"
          class="flex items-center"
        >
          <div class="shrink-0">
            <EveImage
              :object="entry.location.locatable"
              :size="256"
              tailwind_class="h-12 w-12 rounded-full"
            />
          </div>
          <div class="ml-4">
            <SectionHeading
              :level="3"
              class="whitespace-normal"
            >
              {{ entry.location.locatable.name }}
            </SectionHeading>
          </div>
        </div>
      </div>
    </div>

    <div class="sm:grid sm:grid-cols-3 sm:gap-4 sm:items-center sm:border-t sm:border-line sm:py-5">
      <div class="block text-sm font-medium text-content-muted">
        {{ trans('Client') }}
      </div>
      <div class="mt-1 sm:mt-0 sm:col-span-2">
        <EntityByIdBlock :id="entry.client_id" />
      </div>
    </div>
  </div>
</template>

<script setup>
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import EveImage from "@/Shared/EveImage.vue"
import { useLocaleFormat } from "@/composables/useLocaleFormat";
import { useTranslations } from "@/composables/useTranslations";

const { formatNumber } = useLocaleFormat()
const { trans } = useTranslations()

defineProps({
    entry: {
        required: true,
        type: Object
    }
});
</script>
