<template>
  <HeaderButton @click="open = true">
    {{ trans('Update') }}
  </HeaderButton>
  <SlideOver v-model:open="open">
    <template #title>
      {{ trans('Dispatch Update Job') }}
    </template>
    <DispatchUpdate />
  </SlideOver>
</template>

<script setup>
import { ref } from "vue";
import HeaderButton from "@/Shared/Layout/HeaderButton.vue";
import SlideOver from "@/Shared/Layout/SlideOver.vue";
import DispatchUpdate from "./DispatchUpdate.vue";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations()

const open = ref(false)
</script>
