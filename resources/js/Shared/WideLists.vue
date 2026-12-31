<template>
  <div class="bg-surface-raised shadow-sm dark:ring-1 dark:ring-line overflow-hidden rounded-lg">
    <slot name="header" />
    <ul class="divide-y divide-line">
      <slot name="elements" />
    </ul>
    <slot name="footer" />
  </div>
</template>
