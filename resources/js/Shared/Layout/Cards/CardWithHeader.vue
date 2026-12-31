<template>
  <div class="bg-surface-raised overflow-hidden shadow-sm dark:ring-1 dark:ring-line rounded-lg divide-y divide-line">
    <div class="px-4 py-5 sm:px-6">
      <slot name="header" />
    </div>
    <div>
      <slot />
    </div>
  </div>
</template>
