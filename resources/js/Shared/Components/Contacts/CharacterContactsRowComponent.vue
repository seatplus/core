<template>
  <li
    data-test="contact-row"
    class="grid grid-cols-3 items-center gap-y-3 bg-surface-raised px-1 py-4 hover:bg-surface-muted sm:grid-cols-12 sm:px-3 sm:py-1"
  >
    <EntityByIdBlock
      :id="entry.contact_id"
      :image-size="10"
      name-font-size="base"
      class="col-span-3 min-w-0 px-3 sm:col-span-4"
    />
    <div
      class="col-span-3 flex-wrap gap-1 px-3 sm:col-span-2 sm:flex"
      :class="entry.labels?.length ? 'flex' : 'hidden'"
    >
      <Badge
        v-for="label in entry.labels"
        :key="label.id"
      >
        {{ label.label_name }}
      </Badge>
    </div>
    <div
      v-for="{ label, value } in standings"
      :key="label"
      class="self-end px-3 text-right sm:col-span-2 sm:self-center"
    >
      <span class="block text-sm text-content-muted sm:hidden">
        {{ label }}
      </span>
      <span
        v-if="value === null"
        class="text-content-muted"
      >
        <span aria-hidden="true">—</span>
        <span class="sr-only">{{ trans('Not set') }}</span>
      </span>
      <span
        v-else
        class="font-medium tabular-nums"
        :class="standingClass(value)"
      >
        {{ value > 0 ? `+${value}` : value }}
      </span>
    </div>
  </li>
</template>

<script setup>
import { computed } from "vue";
import Badge from "@/Shared/Layout/Badge.vue";
import EntityByIdBlock from "@/Shared/Layout/Eve/EntityByIdBlock.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const props = defineProps({
    entry: {
        required: true,
        type: Object,
    },
});

const standings = computed(() => [
    { label: trans('Standing'), value: props.entry.standing ?? null },
    { label: trans('Corporation'), value: props.entry.corporation_standing ?? null },
    { label: trans('Alliance'), value: props.entry.alliance_standing ?? null },
])

function standingClass(value) {
    if (value > 0) {
        return 'text-success-content'
    }

    return value < 0 ? 'text-danger-content' : 'text-content-muted'
}
</script>
