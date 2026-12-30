<template>
  <div class="bg-surface-raised overflow-hidden shadow-sm dark:ring-1 dark:ring-line rounded-lg divide-y divide-line">
    <div class="px-4 py-5 sm:px-6">
      <!---->
      <!-- Content goes here -->
      <slot name="header" />
      <!-- We use less vertical padding on card headers on desktop than on body sections -->
    </div>
    <div>
      <!--class="px-4 py-5 sm:p-6"-->
      <!-- Content goes here -->
      <slot />
    </div>
  </div>
</template>

<style scoped>

</style>
