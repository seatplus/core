<template>
  <component
    :is="isInertiaButton ? Link : 'div'"
    as="button"
    :href="href"
    :method="method"
    :data="data"
    class="inline-flex items-center border border-line-strong shadow-xs rounded-md text-content-secondary bg-surface-raised hover:bg-surface-muted focus:outline-hidden focus:ring-2 focus:ring-offset-2 focus:ring-offset-surface-raised focus:ring-focus"
    :class="{'px-2.5 py-1.5 text-xs font-medium' : buttonSize === 'xs', 'px-3 py-2 text-sm leading-4 font-medium' : buttonSize === 'small', 'px-4 py-2 text-sm font-medium' : buttonSize === 'medium', 'cursor-pointer' : !isInertiaButton}"
    @click="$emit('click')"
  >
    <slot />
  </component>
</template>

<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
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
</script>
