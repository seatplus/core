<template>
  <Modal
    v-model="open"
    :width="width"
  >
    <div class="px-4 pt-5 pb-4 sm:p-6">
      <div class="absolute top-0 right-0 z-20 pt-4 pr-4">
        <IconButton
          :icon="XMarkIcon"
          :label="trans('Close')"
          button-size="large"
          class="-m-1"
          @click="open = false"
        />
      </div>
      <slot />
    </div>
  </Modal>
</template>

<script setup>
import { computed } from 'vue'
import { XMarkIcon } from '@heroicons/vue/24/outline'
import IconButton from '@/Shared/Layout/IconButton.vue'
import Modal from './Modal.vue'
import { useTranslations } from '@/composables/useTranslations';

const { trans } = useTranslations();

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

const open = computed({
    get: () => props.modelValue,
    set: (value) => emit('update:modelValue', value),
})
</script>
