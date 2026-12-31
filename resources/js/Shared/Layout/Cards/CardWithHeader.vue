<template>
  <Card
    :padded="false"
    class="divide-y divide-line"
  >
    <div class="px-4 py-5 sm:px-6">
      <slot name="header" />
    </div>
    <div data-below-heading>
      <slot />
    </div>
  </Card>
</template>

<script setup>
import Card from '@/Shared/Layout/Cards/Card.vue';
</script>
