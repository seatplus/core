<template>
  <transition
    leave-active-class="duration-500"
  >
    <div
      v-show="open"
      class="fixed inset-0 overflow-hidden z-20"
    >
      <div class="absolute inset-0 overflow-hidden">
        <transition
          enter-active-class="ease-in-out duration-500"
          enter-from-class="opacity-0"
          enter-to-class="opacity-100"
          leave-active-class="ease-in-out duration-500"
          leave-from-class="opacity-100"
          leave-to-class="opacity-0"
        >
          <div
            v-if="open"
            class="absolute inset-0 bg-scrim/75 transition-opacity"
            @click="close"
          />
        </transition>

        <section class="absolute inset-y-0 right-0 pl-10 max-w-full flex">
          <transition
            enter-active-class="transform transition ease-in-out duration-500 sm:duration-700"
            enter-from-class="translate-x-full"
            enter-to-class="translate-x-0"
            leave-active-class="transform transition ease-in-out duration-500 sm:duration-700"
            leave-from-class="translate-x-0"
            leave-to-class="translate-x-full"
          >
            <div
              v-if="open"
              class="w-screen max-w-md"
            >
              <FocusTrap
                class="h-full"
                :initial-focus="panel"
                :features="trapFeatures"
              >
                <div
                  ref="panel"
                  role="dialog"
                  aria-modal="true"
                  :aria-labelledby="titleId"
                  tabindex="-1"
                  class="h-full flex flex-col space-y-6 py-6 bg-surface-overlay shadow-xl dark:border-l dark:border-line overflow-y-scroll outline-none"
                >
                  <header class="px-6">
                    <div class="flex items-start justify-between space-x-3">
                      <h2
                        :id="titleId"
                        class="text-lg leading-7 font-medium text-content"
                      >
                        <slot name="title" />
                      </h2>
                      <div class="h-7 flex items-center">
                        <button
                          type="button"
                          aria-label="Close panel"
                          class="rounded-md text-content-subtle hover:text-content-muted transition ease-in-out duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus"
                          @click="close"
                        >
                          <svg
                            class="h-6 w-6"
                            fill="none"
                            viewBox="0 0 24 24"
                            stroke="currentColor"
                            aria-hidden="true"
                          >
                            <path
                              stroke-linecap="round"
                              stroke-linejoin="round"
                              stroke-width="2"
                              d="M6 18L18 6M6 6l12 12"
                            />
                          </svg>
                        </button>
                      </div>
                    </div>
                  </header>
                  <slot />
                </div>
              </FocusTrap>
            </div>
          </transition>
        </section>
      </div>
    </div>
  </transition>
</template>

<script setup>
import { ref, useId } from "vue";
import { FocusTrap } from "@headlessui/vue";
import { trapFeatures, useDialog } from "@/composables/useDialog";

const props = defineProps({
    open: Boolean
});

const emit = defineEmits(['update:open']);

const titleId = useId()
const panel = ref(null)

const close = () => emit('update:open', false)

useDialog(() => props.open, close)
</script>
