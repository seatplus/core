<template>
  <li>
    <component
      :is="tag"
      v-bind="{ ...elementProps, ...$attrs }"
      class="flex items-center gap-4 px-4 py-4 text-sm text-content-muted sm:px-6"
      :class="{ [interactiveClasses]: isInteractive }"
    >
      <slot name="leading" />
      <component
        :is="isInteractive ? 'span' : 'div'"
        class="block min-w-0 flex-1"
      >
        <slot />
      </component>
      <slot name="trailing" />
    </component>
  </li>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    href: {
        type: String,
        default: '',
    },
    external: {
        type: Boolean,
        default: false,
    },
    button: {
        type: Boolean,
        default: false,
    },
});

const interactiveClasses = 'w-full cursor-pointer text-left transition-colors duration-150 ease-in-out not-aria-disabled:not-aria-[current=true]:hover:bg-surface-muted aria-[current=true]:bg-accent-soft aria-disabled:cursor-default focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus';

const tag = computed(() => {
    if (props.button) {
        return 'button';
    }

    if (props.href) {
        return props.external ? 'a' : Link;
    }

    return 'div';
});

const isInteractive = computed(() => tag.value !== 'div');

const elementProps = computed(() => {
    if (props.button) {
        return { type: 'button' };
    }

    return props.href ? { href: props.href } : {};
});
</script>
