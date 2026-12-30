<template>
  <div>
    <transition
      enter-active-class="ease-out duration-300"
      enter-from-class="opacity-0"
      enter-to-class="opacity-100"
      leave-active-class="ease-in duration-200"
      leave-from-class="opacity-100"
      leave-to-class="opacity-0"
    >
      <div
        v-if="modelValue"
        class="fixed bottom-0 z-10 inset-x-0 px-4 pb-4 sm:inset-0 sm:flex sm:items-center sm:justify-center"
      >
        <!-- The negative z-index keeps the backdrop below the panel, which has no stacking context of its own. -->
        <div class="fixed inset-0 transition-opacity -z-10">
          <div
            class="absolute inset-0 bg-scrim/75"
            @click="close"
          />
        </div>
        <transition
          enter-active-class="ease-out duration-300"
          enter-from-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
          enter-to-class="opacity-100 translate-y-0 sm:scale-100"
          leave-active-class="ease-in duration-200"
          leave-from-class="opacity-100 translate-y-0 sm:scale-100"
          leave-to-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        >
          <div
            v-if="modelValue"
            class="bg-surface-overlay rounded-lg overflow-hidden shadow-xl transition-all dark:ring-1 dark:ring-line sm:max-w-lg sm:w-full"
          >
            <FocusTrap
              :initial-focus="panel"
              :features="trapFeatures"
            >
              <div
                ref="panel"
                role="dialog"
                aria-modal="true"
                :aria-labelledby="labelledby"
                tabindex="-1"
                class="outline-none"
              >
                <slot />
              </div>
            </FocusTrap>
          </div>
        </transition>
      </div>
    </transition>
  </div>
</template>

<script setup>
import { ref } from "vue";
import { FocusTrap } from "@headlessui/vue";
import { trapFeatures, useDialog } from "@/composables/useDialog";

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false
    },
    // The id of the element with the title.
    labelledby: {
        type: String,
        required: true
    }
});

const emit = defineEmits(['update:modelValue']);

const panel = ref(null)

const close = () => emit('update:modelValue', false)

useDialog(() => props.modelValue, close)
</script>
