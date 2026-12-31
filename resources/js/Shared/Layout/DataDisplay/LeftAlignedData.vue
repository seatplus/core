<template>
  <div class="py-4 sm:py-5 sm:grid sm:grid-cols-3 sm:gap-4 sm:px-6">
    <dt class="text-sm text-content-muted">
      <slot name="title" />
    </dt>
    <dd class="mt-1 text-sm font-medium text-content sm:mt-0 sm:col-span-2">
      <slot name="description" />
    </dd>
  </div>
</template>
