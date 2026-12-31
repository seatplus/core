<template>
  <component
    :is="isInertiaButton ? Link : 'button'"
    v-bind="elementProps"
    class="inline-flex items-center justify-center border shadow-xs rounded-md font-medium cursor-pointer transition-colors duration-150 ease-in-out focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus disabled:cursor-not-allowed disabled:opacity-50"
    :class="[variantClasses[variant], sizeClasses[buttonSize]]"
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
    }
});

defineEmits(['click']);

const variantClasses = {
    primary: 'border-transparent text-solid-content bg-accent-solid not-disabled:hover:bg-accent-solid-hover',
    secondary: 'border-line-strong text-content-secondary bg-surface-raised not-disabled:hover:bg-surface-muted',
    danger: 'border-transparent text-solid-content bg-danger-solid not-disabled:hover:bg-danger-solid-hover',
};

const sizeClasses = {
    xs: 'px-2.5 py-1.5 text-xs',
    small: 'px-3 py-2 text-sm leading-4',
    medium: 'px-4 py-2 text-sm',
    large: 'px-5 py-2.5 text-base',
};

const elementProps = computed(() => props.isInertiaButton
    ? { as: 'button', href: props.href, method: props.method, data: props.data }
    : { type: 'button' });
</script>
