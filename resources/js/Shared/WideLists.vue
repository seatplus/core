<template>
  <Card :padded="false">
    <slot name="header" />
    <ul class="divide-y divide-line">
      <slot name="elements" />
    </ul>
    <slot name="footer" />
  </Card>
</template>

<script setup>
import Card from "@/Shared/Layout/Cards/Card.vue";
</script>
