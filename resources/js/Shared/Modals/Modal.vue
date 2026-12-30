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
        v-if="open"
        class="fixed bottom-0 z-10 inset-x-0 px-4 pb-4 sm:inset-0 sm:flex sm:items-center sm:justify-center"
      >
        <!-- The negative z-index keeps the backdrop below the panel, which has no stacking context of its own. -->
        <div class="fixed inset-0 transition-opacity -z-10">
          <div
            class="absolute inset-0 bg-scrim/75"
            @click="toggle"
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
          <slot />
        </transition>
      </div>
    </transition>
  </div>
</template>

<script setup>
import { ref, watch } from "vue";

const props = defineProps({
    modelValue: {
        type: Boolean,
        default: false
    }
});

const emit = defineEmits(['update:modelValue']);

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
