<template>
  <div class="bg-surface-raised shadow-sm overflow-hidden dark:ring-1 dark:ring-line sm:rounded-lg">
    <div class="px-4 py-5 sm:px-6">
      <slot name="header">
        <h3 class="text-lg leading-6 font-medium text-content">
          <slot name="title" />
        </h3>
        <p class="mt-1 max-w-2xl text-sm text-content-muted">
          <slot name="description" />
        </p>
      </slot>
    </div>
    <div class="border-t border-line px-4 py-5 sm:p-0">
      <dl class="sm:divide-y sm:divide-line">
        <slot />
      </dl>
    </div>
  </div>
</template>
