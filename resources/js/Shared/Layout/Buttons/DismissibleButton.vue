<template>
  <span class="inline-flex items-center py-0.5 pl-2 pr-0.5 rounded-full text-xs font-medium bg-accent-soft text-accent-soft-content">
    {{ name }}
    <button
      type="button"
      class="shrink-0 ml-0.5 h-4 w-4 rounded-full inline-flex items-center justify-center text-accent-soft-content hover:bg-accent-soft-hover focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
      @click="removeEntry"
    >
      <span class="sr-only">{{ trans('Remove :name', { name: name }) }}</span>
      <svg
        class="h-2 w-2"
        stroke="currentColor"
        fill="none"
        viewBox="0 0 8 8"
        aria-hidden="true"
      >
        <path
          stroke-linecap="round"
          stroke-width="1.5"
          d="M1 1l6 6m0-6L1 7"
        />
      </svg>
    </button>
  </span>
</template>

<script setup>
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    id: {
        type: [Number, String],
        required: true
    },
    name: {
        type: String,
        required: true
    },
});

const emit = defineEmits(['remove']);

const { trans } = useTranslations();

function removeEntry() {
    emit('remove', props.id)
}
</script>
