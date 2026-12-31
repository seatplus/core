<template>
  <!-- Headless UI makes everything around the dialog inert, but the toasts have to stay usable. -->
  <teleport to="#destination">
    <TransitionRoot
      as="template"
      :show="open"
      @after-leave="returnFocus"
    >
      <Dialog
        as="div"
        class="fixed inset-0 z-20 overflow-hidden"
        :initial-focus="panel"
        @close="close"
      >
        <TransitionChild
          as="template"
          enter="ease-in-out duration-500"
          enter-from="opacity-0"
          enter-to="opacity-100"
          leave="ease-in-out duration-300"
          leave-from="opacity-100"
          leave-to="opacity-0"
        >
          <DialogOverlay class="absolute inset-0 bg-scrim/75 transition-opacity" />
        </TransitionChild>

        <div class="absolute inset-y-0 right-0 flex max-w-full pl-10">
          <!-- The content is unmounted after the transition, and a selection only applies then. -->
          <TransitionChild
            as="template"
            enter="transform transition ease-in-out duration-500 sm:duration-700"
            enter-from="translate-x-full"
            enter-to="translate-x-0"
            leave="transform transition ease-in-out duration-300"
            leave-from="translate-x-0"
            leave-to="translate-x-full"
          >
            <div
              ref="panel"
              tabindex="-1"
              data-test="slide-over"
              class="flex w-screen max-w-md flex-col space-y-6 overflow-y-scroll bg-surface-overlay py-6 shadow-xl outline-none dark:border-l dark:border-line"
            >
              <header class="px-6">
                <div class="flex items-start justify-between space-x-3">
                  <DialogTitle class="text-lg leading-7 font-medium text-content">
                    <slot name="title" />
                  </DialogTitle>
                  <div class="h-7 flex items-center">
                    <IconButton
                      :icon="XMarkIcon"
                      :label="trans('Close panel')"
                      button-size="large"
                      class="-m-1"
                      @click="close"
                    />
                  </div>
                </div>
              </header>
              <slot />
            </div>
          </TransitionChild>
        </div>
      </Dialog>
    </TransitionRoot>
  </teleport>
</template>

<script setup>
import { ref } from "vue";
import { Dialog, DialogOverlay, DialogTitle, TransitionChild, TransitionRoot } from "@headlessui/vue";
import { XMarkIcon } from "@heroicons/vue/24/outline";
import IconButton from "@/Shared/Layout/IconButton.vue";
import { useReturnFocus } from "@/composables/useReturnFocus";
import { useTranslations } from "@/composables/useTranslations";

const props = defineProps({
    open: Boolean
});

const emit = defineEmits(['update:open']);

const { trans } = useTranslations()
const panel = ref(null)

const close = () => emit('update:open', false)
const returnFocus = useReturnFocus(() => props.open)
</script>
