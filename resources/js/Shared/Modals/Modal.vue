<template>
  <!-- Headless UI makes everything around the dialog inert, but the toasts have to stay usable. -->
  <teleport to="#destination">
    <TransitionRoot
      as="template"
      :show="modelValue"
      @after-leave="returnFocus"
    >
      <Dialog
        ref="dialog"
        as="div"
        class="fixed inset-0 z-10 overflow-y-auto"
        :initial-focus="panel"
        @close="close"
      >
        <!-- Not positioned, so a click beside the panel reaches the overlay. -->
        <div class="flex min-h-full items-end justify-center p-4 sm:items-center">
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
              ref="panel"
              tabindex="-1"
              class="relative w-full overflow-hidden rounded-lg bg-surface-overlay shadow-xl outline-none transition-all dark:ring-1 dark:ring-line sm:my-8"
              :class="widthClasses[width]"
            >
              <slot />
            </div>
          </TransitionChild>
        </div>
      </Dialog>
    </TransitionRoot>
  </teleport>
</template>

<script setup>
import { ref, watchPostEffect } from "vue";
import { Dialog, DialogOverlay, TransitionChild, TransitionRoot } from "@headlessui/vue";
import { useReturnFocus } from "@/composables/useReturnFocus";

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false
    },
    // The id of the element with the title. A DialogTitle in the slot needs none.
    labelledby: {
        type: String,
        default: undefined
    },
    width: {
        type: String,
        default: 'lg',
        validator: value => ['lg', 'xl', '2xl', '3xl', '4xl', '5xl'].includes(value)
    }
});

const emit = defineEmits(['update:modelValue']);

const widthClasses = {
    lg: 'sm:max-w-lg',
    xl: 'sm:max-w-xl',
    '2xl': 'sm:max-w-2xl',
    '3xl': 'sm:max-w-3xl',
    '4xl': 'sm:max-w-4xl',
    '5xl': 'sm:max-w-5xl',
}

const dialog = ref(null)
const panel = ref(null)

const close = () => emit('update:modelValue', false)
const returnFocus = useReturnFocus(() => props.modelValue)

// Dialog drops an aria-labelledby that does not come from its DialogTitle.
watchPostEffect(() => {
    if (props.labelledby) {
        dialog.value?.$el?.setAttribute('aria-labelledby', props.labelledby)
    }
})
</script>
