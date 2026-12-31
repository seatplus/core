<template>
  <Modal v-model="open">
    <div class="px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
      <div class="sm:flex sm:items-start">
        <slot name="symbol">
          <div class="mx-auto shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-danger-surface sm:mx-0 sm:h-10 sm:w-10">
            <ExclamationTriangleIcon
              class="h-6 w-6 text-danger-icon"
              aria-hidden="true"
            />
          </div>
        </slot>
        <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
          <DialogTitle
            :as="SectionHeading"
            :level="3"
          >
            <slot name="title" />
          </DialogTitle>
          <div class="mt-2 text-sm leading-5 text-content-muted">
            <slot name="description" />
          </div>
        </div>
      </div>
    </div>
    <div class="flex flex-col gap-3 bg-surface-muted px-4 py-3 sm:flex-row-reverse sm:px-6">
      <slot name="buttons" />
      <Button
        v-if="cancelButton"
        class="w-full sm:w-auto"
        @click="open = false"
      >
        {{ trans('Cancel') }}
      </Button>
    </div>
  </Modal>
</template>

<script setup>
import { computed } from "vue";
import { DialogTitle } from "@headlessui/vue";
import { ExclamationTriangleIcon } from "@heroicons/vue/24/outline";
import Button from "@/Shared/Layout/Button.vue";
import SectionHeading from "@/Shared/Layout/SectionHeading.vue";
import Modal from "./Modal.vue"
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    modelValue: {
        type: Boolean,
        required: true
    },
    cancelButton: {
        type: Boolean,
        default: true
    }
});

const emit = defineEmits(['update:modelValue']);

const open = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
})
</script>
