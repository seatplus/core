<template>
  <DarkSidebar>
    <main
      class="flex-1 relative z-0 overflow-y-auto xl:order-last"
      scroll-region=""
    >
      <slot />
    </main>
    <aside :class="[hideOnSmallerScreens ? 'hidden xl:order-first xl:flex xl:flex-col' : 'order-first flex flex-col', 'relative shrink-0 w-96 border-r border-line']">
      <slot name="aside" />
    </aside>
  </DarkSidebar>
</template>

<script setup>
import DarkSidebar from "./DarkSidebar.vue";

defineProps({
  hideOnSmallerScreens: {
    required: false,
    type: Boolean,
    default: () => true
  }
});
</script>
