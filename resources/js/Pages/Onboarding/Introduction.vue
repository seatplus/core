<template>
  <Card
    :padded="false"
    class="lg:grid lg:grid-cols-3"
  >
    <img
      class="h-64 w-full bg-surface-strong object-cover object-top sm:h-80 lg:h-full lg:min-h-96"
      :src="`https://images.evetech.net/characters/${mainCharacterId}/portrait?size=512`"
      :alt="name"
    >
    <div class="flex flex-col justify-center px-6 py-8 sm:px-10 lg:col-span-2 lg:py-10">
      <h1 class="text-3xl font-bold tracking-tight wrap-break-word text-content">
        {{ name ? trans('Welcome :name', { name }) : trans('Welcome') }}
      </h1>
      <p class="mt-4 max-w-prose text-lg text-content-secondary">
        {{ trans('This is the first step of the onboarding process. If this instance has an open enlistment you can join it and then add additional characters.') }}
      </p>
      <div class="mt-8">
        <slot />
      </div>
    </div>
  </Card>
</template>

<script setup>
import { computed } from "vue";
import Card from "@/Shared/Layout/Cards/Card.vue";
import { useResolveId } from "@/Functions/useResolveId.js";
import { useTranslations } from "@/composables/useTranslations";

const { trans } = useTranslations();

const props = defineProps({
    mainCharacterId: {
        type: Number,
        required: true
    }
});

const resolvedObject = useResolveId(props.mainCharacterId);

const name = computed(() => resolvedObject.value?.name ?? '');
</script>
