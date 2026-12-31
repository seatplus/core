<template>
  <li class="list-none">
    <component
      :is="url ? Link : 'div'"
      v-bind="url ? { href: url } : {}"
      class="relative block transition-colors duration-150 ease-in-out focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus"
      :class="url ? 'hover:bg-surface-muted' : 'has-[a,button]:hover:bg-surface-muted'"
    >
      <div class="flex items-center px-4 py-4 sm:px-6">
        <div class="min-w-0 flex-1 flex items-center">
          <div class="flex overflow-x-visible">
            <slot name="avatar" />
          </div>
          <div class="min-w-0 flex-1 px-4 md:grid md:grid-cols-2 md:gap-4">
            <div>
              <div
                class="text-sm leading-5 font-medium truncate"
                :class="url ? 'text-accent' : 'text-content'"
              >
                <slot name="upper_left" />
              </div>
              <div class="mt-2 flex items-center text-sm leading-5 text-content-muted">
                <slot name="lower_left" />
              </div>
            </div>
            <div class="hidden md:block">
              <div class="text-sm leading-5 text-content">
                <slot name="upper_right" />
              </div>
              <div class="mt-2 flex items-center text-sm leading-5 text-content-muted">
                <slot name="lower_right" />
              </div>
            </div>
          </div>
        </div>
        <div>
          <slot name="navigation" />
        </div>
      </div>
    </component>
  </li>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    url: {
        type: String,
        required: false,
        default: '',
    },
});
</script>
