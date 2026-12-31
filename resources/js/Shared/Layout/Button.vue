<template>
  <component
    :is="tag"
    v-bind="elementProps"
    class="inline-flex items-center justify-center font-medium cursor-pointer transition-colors duration-150 ease-in-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:opacity-50"
    :class="[variantClasses[variant], isText ? textSizeClasses[buttonSize] : sizeClasses[buttonSize]]"
    @click="$emit('click', $event)"
  >
    <slot />
  </component>
</template>

<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    variant: {
        required: false,
        default: 'secondary',
        type: String,
        validator: variant => [
            'primary',
            'secondary',
            'danger',
            'danger-secondary',
            'link',
            'danger-link',
        ].includes(variant)
    },
    buttonSize: {
        required: false,
        default: 'medium',
        type: String,
        validator: size => [
            'xs',
            'small',
            'medium',
            'large',
        ].includes(size)
    },
    href: {
        required: false,
        default: '',
        type: String
    },
    method: {
        required: false,
        default: 'get',
        type: String,
        validator: method => [
            'get',
            'post',
            'delete'
        ].includes(method)
    },
    data: {
        required: false,
        type: Object,
        default: () => new Object
    },
    isInertiaButton: {
        type: Boolean,
        required: false,
        default: true
    },
    external: {
        type: Boolean,
        required: false,
        default: false
    }
});

defineEmits(['click']);

const boxClasses = 'border shadow-xs rounded-md';
const textClasses = 'gap-2 rounded-sm';

const variantClasses = {
    primary: `${boxClasses} border-transparent text-solid-content bg-accent-solid not-disabled:hover:bg-accent-solid-hover`,
    secondary: `${boxClasses} border-line-strong text-content-secondary bg-surface-raised not-disabled:hover:bg-surface-muted`,
    'danger-secondary': `${boxClasses} border-line-strong text-danger-content bg-surface-raised not-disabled:hover:bg-surface-muted`,
    danger: `${boxClasses} border-transparent text-solid-content bg-danger-solid not-disabled:hover:bg-danger-solid-hover`,
    link: `${textClasses} text-accent not-disabled:hover:text-accent-hover`,
    'danger-link': `${textClasses} text-danger-content not-disabled:hover:underline`,
};

const sizeClasses = {
    xs: 'px-2.5 py-1.5 text-xs',
    small: 'px-3 py-2 text-sm leading-4',
    medium: 'px-4 py-2 text-sm',
    large: 'px-5 py-2.5 text-base',
};

const textSizeClasses = {
    xs: 'text-xs',
    small: 'text-sm',
    medium: 'text-sm',
    large: 'text-base',
};

const isText = computed(() => ['link', 'danger-link'].includes(props.variant));

const tag = computed(() => {
    if (props.external) {
        return 'a';
    }

    return props.isInertiaButton && props.href ? Link : 'button';
});

const elementProps = computed(() => {
    if (tag.value === 'a') {
        return { href: props.href };
    }

    return tag.value === Link
        ? { as: 'button', href: props.href, method: props.method, data: props.data }
        : { type: 'button' };
});
</script>
