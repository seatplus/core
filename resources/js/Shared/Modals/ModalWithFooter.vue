<template>
  <Modal v-model="open">
    <div
      v-if="open"
      class="bg-surface-overlay rounded-lg overflow-hidden shadow-xl transition-all dark:ring-1 dark:ring-line sm:max-w-lg sm:w-full"
      role="dialog"
      :aria-labelledby="titleId"
    >
      <div class="px-4 pt-5 pb-4 sm:p-6 sm:pb-4">
        <div class="sm:flex sm:items-start">
          <slot name="symbol">
            <div class="mx-auto shrink-0 flex items-center justify-center h-12 w-12 rounded-full bg-danger-surface sm:mx-0 sm:h-10 sm:w-10">
              <svg
                class="h-6 w-6 text-danger-icon"
                stroke="currentColor"
                aria-hidden="true"
                fill="none"
                viewBox="0 0 24 24"
              >
                <path
                  stroke-linecap="round"
                  stroke-linejoin="round"
                  stroke-width="2"
                  d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"
                />
              </svg>
            </div>
          </slot>
          <div class="mt-3 text-center sm:mt-0 sm:ml-4 sm:text-left">
            <h3
              :id="titleId"
              class="text-lg leading-6 font-medium text-content"
            >
              <slot name="title" />
            </h3>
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
          :is-inertia-button="false"
          class="w-full sm:w-auto"
          @click="toggle"
        >
          Cancel
        </Button>
      </div>
    </div>
  </Modal>
</template>

<script setup>
import { ref, useId, watch } from "vue";
import Button from "@/Shared/Layout/Button.vue";
import Modal from "./Modal.vue"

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

const titleId = useId()
const open = ref(props.modelValue)

watch(() => props.modelValue, (newVal) => {
    open.value = newVal
})

watch(open, (newVal) => {
    emit('update:modelValue', newVal)
})

function toggle() {
    open.value = !open.value
}
</script>
