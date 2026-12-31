<template>
  <span :key="seconds">
    <slot :text="fromNow(timestamp, format)">{{ fromNow(timestamp, format) }}</slot>
  </span>
</template>

<script setup>
import { nextTick, ref } from "vue"
import { useLocaleFormat } from "@/composables/useLocaleFormat";

defineProps({
    timestamp: {
        type: String,
        required: true
    },
    format: {
        type: String,
        required: false,
        default: null
    },
});

const { fromNow } = useLocaleFormat()

const seconds = ref(0)

nextTick(() => {
    setInterval(()  => {
        seconds.value += 1
    }, 1000)
})
</script>
