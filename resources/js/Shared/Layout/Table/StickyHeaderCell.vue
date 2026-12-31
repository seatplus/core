<template>
  <div
    :class="enrichedCell.mobileColumnSpan === 2 ? 'col-span-2' : 'col-span-1'"
    class="px-6 py-4 @3xl:col-span-1 @3xl:py-1"
  >
    <span class="block text-sm text-content-muted @3xl:hidden">
      {{ enrichedCell.label }}
    </span>
    <slot />
  </div>
</template>

<script>
import {useValidateObject} from "@/Functions/useValidateObject";

var schema = {
    label: value => _.isString(value),
    mobileColumnSpan: value => _.isInteger(value) && (2 <= value <= 12),
}

schema.label.required = true
</script>

<script setup>
import {computed} from "vue";

const props = defineProps({
    cell: {
        required: true,
        type: [String, Object],
        validator: cell => _.isObject(cell) ? useValidateObject(cell, schema) : _.isString(cell)
    },
    mobileColumnSpan: {
        required: false,
        type: Number,
        default: 1
    }
});

const enrichedCell = computed(() => {
    return {
        label: _.isString(props.cell) ? props.cell : props.cell.label,
        mobileColumnSpan: _.isString(props.cell) ? 1 : _.get(props.cell, 'mobileColumnSpan', props.mobileColumnSpan),
    }
})
</script>
