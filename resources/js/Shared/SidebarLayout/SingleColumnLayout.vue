<template>
  <DarkSidebar :active-sidebar-element="activeSidebarElement">
    <main class="flex-1 relative z-0 overflow-y-auto">
      <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
        <slot />
      </div>
    </main>
  </DarkSidebar>
</template>

<script setup>
import DarkSidebar from "@/Shared/SidebarLayout/DarkSidebar.vue";

defineProps({
  activeSidebarElement: {
    type: String,
    required: true,
  },
});

</script>
