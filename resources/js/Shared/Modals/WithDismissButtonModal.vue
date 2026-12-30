<template>
  <TransitionRoot
    as="template"
    :show="open"
  >
    <Dialog
      as="div"
      class="fixed z-10 inset-0 overflow-y-auto"
      @close="close()"
    >
      <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
        <TransitionChild
          as="template"
          enter="ease-out duration-300"
          enter-from="opacity-0"
          enter-to="opacity-100"
          leave="ease-in duration-200"
          leave-from="opacity-100"
          leave-to="opacity-0"
        >
          <DialogOverlay class="fixed inset-0 bg-scrim/75 transition-opacity" />
        </TransitionChild>
        <span
          class="hidden sm:inline-block sm:align-middle sm:h-screen"
          aria-hidden="true"
        >&#8203;</span>
        <TransitionChild
          as="template"
          enter="ease-out duration-300"
          enter-from="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
          enter-to="opacity-100 translate-y-0 sm:scale-100"
          leave="ease-in duration-200"
          leave-from="opacity-100 translate-y-0 sm:scale-100"
          leave-to="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        >
          <div
            :class="{'sm:max-w-lg': width === 'lg', 'sm:max-w-xl': width === 'xl', 'sm:max-w-2xl': width === '2xl', 'sm:max-w-3xl': width === '3xl', 'sm:max-w-4xl': width === '4xl', 'sm:max-w-5xl': width === '5xl' }"
            class="relative inline-block align-bottom bg-surface-overlay rounded-lg px-4 pt-5 pb-4 text-left overflow-hidden shadow-xl transition-all dark:ring-1 dark:ring-line sm:my-8 sm:align-middle sm:w-full sm:p-6"
          >
            <div class="absolute top-0 right-0 z-20 pt-4 pr-4">
              <button
                type="button"
                class="block rounded-md text-content-subtle hover:text-content-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                @click="close()"
              >
                <span class="sr-only">Close</span>
                <XMarkIcon
                  class="h-6 w-6"
                  aria-hidden="true"
                />
              </button>
            </div>
            <slot />
          </div>
        </TransitionChild>
      </div>
    </Dialog>
  </TransitionRoot>
</template>

<script setup>
import { computed } from 'vue'
import { Dialog, DialogOverlay, TransitionChild, TransitionRoot } from '@headlessui/vue'
import { XMarkIcon } from '@heroicons/vue/24/outline'

const props = defineProps({
    modelValue: {
        required: true,
        type: Boolean
    },
    width: {
        required: false,
        type: String,
        validator: value => ['lg', 'xl', '2xl', '3xl', '4xl', '5xl'].includes(value),
        default: 'lg'
    }
});

const emit = defineEmits(['update:modelValue']);

const open = computed(() => props.modelValue)
const close = () => emit('update:modelValue', false)
</script>
