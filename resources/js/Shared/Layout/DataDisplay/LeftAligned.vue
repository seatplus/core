<template>
  <Card :padded="false">
    <div class="px-4 py-5 sm:px-6">
      <slot name="header">
        <SectionHeading :level="3">
          <slot name="title" />
          <template #description>
            <slot name="description" />
          </template>
        </SectionHeading>
      </slot>
    </div>
    <div class="border-t border-line px-4 py-5 sm:p-0">
      <dl class="sm:divide-y sm:divide-line">
        <slot />
      </dl>
    </div>
  </Card>
</template>

<script setup>
import Card from '@/Shared/Layout/Cards/Card.vue';
import SectionHeading from '@/Shared/Layout/SectionHeading.vue';
</script>
